<?php

namespace EyeBeam\CodeChanges;

use Illuminate\Support\Str;
use PhpParser\Error;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/**
 * Adds code to a file with a class. It reads the file to find the right place,
 * and puts new text there. All other text stays exactly as the person wrote it.
 */
class PhpClassFile
{
    private const string INDENTATION_IN_NEW_CODE = '    ';

    private readonly string $lineEnding;

    private Class_ $class;

    private ?Namespace_ $namespace;

    /** @var list<Stmt> */
    private array $statementsAroundClass;

    /**
     * @throws CodeChangeProblem
     */
    public function __construct(private string $code, private readonly string $className)
    {
        $this->lineEnding = str_contains($code, "\r\n") ? "\r\n" : "\n";
        $this->readCode();
    }

    public function code(): string
    {
        return $this->code;
    }

    /**
     * Makes a class usable by its short name.
     *
     * @return string The name to use in the code. This is the full name when the short one already means something else.
     */
    public function importClass(string $fullClassName): string
    {
        $shortName = class_basename($fullClassName);
        $ownNamespace = (string) $this->namespace?->name;
        $importedNames = $this->listImports();

        foreach ($importedNames as $nameInFile => $importedClassName) {
            if (strcasecmp($importedClassName, $fullClassName) === 0) {
                return $nameInFile;
            }
        }

        $shortNameIsTaken = in_array(strtolower($shortName), array_map(strtolower(...), array_keys($importedNames)), true);

        if (! $shortNameIsTaken && $fullClassName === ltrim("{$ownNamespace}\\{$shortName}", '\\')) {
            return $shortName;
        }

        $shortNameIsTaken = $shortNameIsTaken
            || strcasecmp($shortName, class_basename($this->className)) === 0
            || class_exists("{$ownNamespace}\\{$shortName}");

        return ! $shortNameIsTaken && $this->addImport($fullClassName) ? $shortName : "\\{$fullClassName}";
    }

    public function hasMethod(string $methodName): bool
    {
        return $this->class->getMethod($methodName) !== null;
    }

    public function hasProperty(string $propertyName): bool
    {
        return $this->class->getProperty($propertyName) !== null;
    }

    /**
     * Adds a method at the end of the class.
     *
     * @param  string  $methodCode  Indented as if the class did not exist.
     */
    public function addMethod(string $methodCode): void
    {
        $classIndentation = $this->indentationAt($this->class->getStartFilePos());
        $firstMember = $this->class->stmts[0] ?? null;
        $memberIndentation = $firstMember === null
            ? $classIndentation.self::INDENTATION_IN_NEW_CODE
            : $this->indentationAt($firstMember->getStartFilePos());
        $oneLevel = Str::after($memberIndentation, $classIndentation) ?: self::INDENTATION_IN_NEW_CODE;

        $lines = array_map(function (string $line) use ($memberIndentation, $oneLevel): string {
            $lineWithoutIndentation = ltrim($line, ' ');
            $numberOfLevels = intdiv(strlen($line) - strlen($lineWithoutIndentation), strlen(self::INDENTATION_IN_NEW_CODE));

            return $lineWithoutIndentation === '' ? '' : $memberIndentation.str_repeat($oneLevel, $numberOfLevels).$lineWithoutIndentation;
        }, explode("\n", trim($methodCode)));

        $closingBrace = $this->class->getEndFilePos();
        $codeBefore = rtrim(substr($this->code, 0, $closingBrace));
        $isEmptyClass = str_ends_with($codeBefore, '{');

        $this->changeCode(
            $codeBefore
            .str_repeat($this->lineEnding, $isEmptyClass ? 1 : 2)
            .implode($this->lineEnding, $lines)
            .$this->lineEnding.$classIndentation
            .substr($this->code, $closingBrace),
        );
    }

    /**
     * @param  array<string, string>  $itemCodes  The code of each new item, by the field it is about.
     * @return bool False when the class does not list the items in this property itself.
     */
    public function addToArrayInProperty(string $propertyName, array $itemCodes): bool
    {
        $array = $this->class->getProperty($propertyName)?->props[0]->default;

        return $array instanceof Array_ && $this->addToArray($array, $itemCodes);
    }

    /**
     * @param  array<string, string>  $itemCodes
     * @return bool False when the method does not end by returning a plain array.
     */
    public function addToArrayInMethod(string $methodName, array $itemCodes): bool
    {
        $statements = $this->class->getMethod($methodName)->stmts ?? [];
        $lastStatement = end($statements);

        return $lastStatement instanceof Return_
            && $lastStatement->expr instanceof Array_
            && $this->addToArray($lastStatement->expr, $itemCodes);
    }

    /**
     * @param  array<string, string>  $itemCodes
     * @return bool False when the class does not have this attribute with a plain list.
     */
    public function addToArrayInAttribute(string $attributeClass, array $itemCodes): bool
    {
        foreach ($this->class->attrGroups as $attributeGroup) {
            foreach ($attributeGroup->attrs as $attribute) {
                if ($attribute->name->toString() !== $attributeClass || $attribute->args === []) {
                    continue;
                }

                $firstValue = $attribute->args[0]->value;

                if ($firstValue instanceof Array_) {
                    return $this->addToArray($firstValue, $itemCodes);
                }

                $listedNames = array_map(
                    fn (Arg $argument): ?string => $argument->value instanceof String_ ? $argument->value->value : null,
                    $attribute->args,
                );
                $missingItems = array_diff_key($itemCodes, array_flip(array_filter($listedNames)));

                if ($missingItems !== []) {
                    $this->insert(end($attribute->args)->getEndFilePos() + 1, ', '.implode(', ', $missingItems));
                }

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $itemCodes
     */
    private function addToArray(Array_ $array, array $itemCodes): bool
    {
        foreach ($array->items as $item) {
            $nameNode = $item?->key ?? $item?->value;

            if ($nameNode instanceof String_) {
                unset($itemCodes[$nameNode->value]);
            }
        }

        if ($itemCodes === []) {
            return true;
        }

        $closingBracket = $array->getEndFilePos();
        $lastItem = end($array->items);

        if ($lastItem === false || $lastItem === null) {
            return $this->addToEmptyArray($array, $itemCodes);
        }

        $positionAfterLastItem = $lastItem->getEndFilePos() + 1;
        $textAfterLastItem = substr($this->code, $positionAfterLastItem, $closingBracket - $positionAfterLastItem);

        if (! $this->isFirstOnItsLine($lastItem->getStartFilePos())) {
            $this->insert($positionAfterLastItem, ', '.implode(', ', $itemCodes));

            return true;
        }

        $indentation = $this->indentationAt($lastItem->getStartFilePos());

        // A comment behind the last item stays behind that item.
        if (preg_match('/^\s*,[^\n]*\n/', $textAfterLastItem, $restOfLine) === 1) {
            $newLines = array_map(fn (string $itemCode): string => "{$indentation}{$itemCode},{$this->lineEnding}", $itemCodes);
            $this->insert($positionAfterLastItem + strlen($restOfLine[0]), implode('', $newLines));
        } else {
            $newLines = array_map(fn (string $itemCode): string => ",{$this->lineEnding}{$indentation}{$itemCode}", $itemCodes);
            $this->insert($positionAfterLastItem, implode('', $newLines));
        }

        return true;
    }

    /**
     * @param  array<string, string>  $itemCodes
     */
    private function addToEmptyArray(Array_ $array, array $itemCodes): bool
    {
        $closingBracket = $array->getEndFilePos();
        $arrayCode = substr($this->code, $array->getStartFilePos(), $closingBracket - $array->getStartFilePos());

        // Anything else between the brackets is a comment, which has no clear place.
        if (preg_match('/^(?:\[|array\s*\()(\s*)$/i', $arrayCode, $matches) !== 1) {
            return false;
        }

        $textBeforeClosingBracket = substr($this->code, 0, $closingBracket - strlen($matches[1]));
        $closingIndentation = $this->indentationAt($closingBracket);
        $newCode = str_contains($matches[1], "\n")
            ? $this->lineEnding.implode('', array_map(
                fn (string $itemCode): string => $closingIndentation.self::INDENTATION_IN_NEW_CODE.$itemCode.','.$this->lineEnding,
                $itemCodes,
            )).$closingIndentation
            : implode(', ', $itemCodes);

        $this->changeCode($textBeforeClosingBracket.$newCode.substr($this->code, $closingBracket));

        return true;
    }

    /**
     * @return array<string, string> The full name of each imported class, by its name in this file.
     */
    private function listImports(): array
    {
        $imports = [];

        foreach ($this->statementsAroundClass as $statement) {
            if (! $statement instanceof Use_ && ! $statement instanceof GroupUse) {
                continue;
            }

            foreach ($statement->uses as $import) {
                $isClass = in_array(Use_::TYPE_NORMAL, [$statement->type, $import->type], true);

                if ($isClass) {
                    $namespace = $statement instanceof GroupUse ? $statement->prefix->toString().'\\' : '';
                    $imports[$import->getAlias()->toString()] = $namespace.$import->name->toString();
                }
            }
        }

        return $imports;
    }

    private function addImport(string $fullClassName): bool
    {
        $importCode = "use {$fullClassName};";

        /** @var list<Use_> $classImports */
        $classImports = array_values(array_filter(
            $this->statementsAroundClass,
            fn (Stmt $statement): bool => $statement instanceof Use_ && $statement->type === Use_::TYPE_NORMAL,
        ));

        if ($classImports === []) {
            // Only a namespace with a ";" has one obvious place for the first import.
            if ($this->namespace?->name === null || $this->namespace->getAttribute('kind') !== Namespace_::KIND_SEMICOLON) {
                return false;
            }

            $endOfNamespaceLine = strpos($this->code, ';', $this->namespace->name->getEndFilePos()) + 1;
            $this->insert($endOfNamespaceLine, $this->lineEnding.$this->lineEnding.$importCode);

            return true;
        }

        $sortableName = fn (string $className): string => strtolower(str_replace('\\', ' ', $className));
        $importedNames = array_map(fn (Use_ $import): string => $sortableName($import->uses[0]->name->toString()), $classImports);
        $sortedNames = $importedNames;
        sort($sortedNames, SORT_STRING);

        if ($sortedNames === $importedNames) {
            foreach ($importedNames as $position => $importedName) {
                if (strcmp($sortableName($fullClassName), $importedName) < 0) {
                    $this->insert($classImports[$position]->getStartFilePos(), $importCode.$this->lineEnding);

                    return true;
                }
            }
        }

        $this->insert(end($classImports)->getEndFilePos() + 1, $this->lineEnding.$importCode);

        return true;
    }

    private function isFirstOnItsLine(int $position): bool
    {
        return trim($this->textOfLineBefore($position)) === '';
    }

    private function indentationAt(int $position): string
    {
        preg_match('/^[ \t]*/', $this->textOfLineBefore($position), $matches);

        return $matches[0];
    }

    private function textOfLineBefore(int $position): string
    {
        return Str::afterLast("\n".substr($this->code, 0, $position), "\n");
    }

    private function insert(int $position, string $newCode): void
    {
        $this->changeCode(substr($this->code, 0, $position).$newCode.substr($this->code, $position));
    }

    private function changeCode(string $newCode): void
    {
        $this->code = $newCode;
        $this->readCode();
    }

    private function readCode(): void
    {
        try {
            $statements = (new ParserFactory)->createForHostVersion()->parse($this->code) ?? [];
        } catch (Error $error) {
            throw new CodeChangeProblem("The file of {$this->className} could not be read: {$error->getMessage()}", previous: $error);
        }

        $statements = (new NodeTraverser(new NameResolver))->traverse($statements);
        $isThisClass = fn ($node): bool => $node instanceof Class_ && $node->namespacedName?->toString() === $this->className;

        $this->class = (new NodeFinder)->findFirst($statements, $isThisClass)
            ?? throw new CodeChangeProblem("The class {$this->className} was not found in its file.");
        $this->namespace = null;
        $this->statementsAroundClass = $statements;

        foreach ($statements as $statement) {
            if ($statement instanceof Namespace_ && (new NodeFinder)->findFirst($statement->stmts, $isThisClass) !== null) {
                $this->namespace = $statement;
                $this->statementsAroundClass = $statement->stmts;
            }
        }
    }
}

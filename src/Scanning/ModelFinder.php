<?php

namespace EyeBeam\Scanning;

use Illuminate\Database\Eloquent\Model;
use PhpToken;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * Finds the model classes in a project's model folders.
 */
class ModelFinder
{
    /**
     * @param  list<string>  $modelFolders
     * @param  list<class-string>  $skippedModels
     */
    public function __construct(
        private readonly array $modelFolders,
        private readonly array $skippedModels = [],
    ) {}

    /**
     * @param  callable(string $className, Throwable $error): void  $whenClassCannotBeLoaded
     * @return list<class-string<Model>>
     */
    public function findModelClasses(callable $whenClassCannotBeLoaded): array
    {
        $existingFolders = array_filter($this->modelFolders, is_dir(...));

        if ($existingFolders === []) {
            return [];
        }

        $modelClasses = [];

        foreach (Finder::create()->files()->name('*.php')->in($existingFolders) as $phpFile) {
            $className = $this->readClassName($phpFile->getContents());

            if ($className === null || in_array($className, $this->skippedModels, true)) {
                continue;
            }

            try {
                if ($this->isUsableModel($className)) {
                    $modelClasses[] = $className;
                }
            } catch (Throwable $error) {
                $whenClassCannotBeLoaded($className, $error);
            }
        }

        $modelClasses = array_values(array_unique($modelClasses));
        sort($modelClasses);

        return $modelClasses;
    }

    private function isUsableModel(string $className): bool
    {
        return class_exists($className)
            && is_subclass_of($className, Model::class)
            && ! (new ReflectionClass($className))->isAbstract();
    }

    /**
     * Reads the full name of the first class in a file without running the file.
     */
    private function readClassName(string $phpCode): ?string
    {
        $namespace = '';
        $tokens = array_values(array_filter(
            PhpToken::tokenize($phpCode),
            fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        foreach ($tokens as $position => $token) {
            $nextToken = $tokens[$position + 1] ?? null;

            if ($token->is(T_NAMESPACE) && $nextToken?->is([T_STRING, T_NAME_QUALIFIED])) {
                $namespace = $nextToken->text.'\\';
            }

            if ($token->is(T_CLASS) && $nextToken?->is(T_STRING)) {
                return $namespace.$nextToken->text;
            }
        }

        return null;
    }
}

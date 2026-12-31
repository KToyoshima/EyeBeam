<?php

namespace EyeBeam\Tests;

use EyeBeam\CodeChanges\CodeChangeProblem;
use EyeBeam\CodeChanges\PhpClassFile;
use PHPUnit\Framework\TestCase;

class PhpClassFileTest extends TestCase
{
    public function test_new_code_follows_the_style_of_the_file(): void
    {
        $code = "<?php\r\n\r\nnamespace Bakery;\r\n\r\nclass Bread\r\n{\r\n\tprotected \$casts = [\r\n\t\t'weight' => 'integer', // in grams\r\n\t];\r\n}\r\n";
        $file = new PhpClassFile($code, 'Bakery\Bread');

        $returnType = $file->importClass('Illuminate\Database\Eloquent\Relations\HasMany');
        $file->addMethod("public function slices(): {$returnType}\n{\n    return \$this->hasMany(Slice::class);\n}");
        $this->assertTrue($file->addToArrayInProperty('casts', ['baked_at' => "'baked_at' => 'datetime'"]));

        $this->assertSame(
            "<?php\r\n\r\nnamespace Bakery;\r\n\r\nuse Illuminate\\Database\\Eloquent\\Relations\\HasMany;\r\n\r\nclass Bread\r\n{\r\n"
            ."\tprotected \$casts = [\r\n\t\t'weight' => 'integer', // in grams\r\n\t\t'baked_at' => 'datetime',\r\n\t];\r\n\r\n"
            ."\tpublic function slices(): HasMany\r\n\t{\r\n\t\treturn \$this->hasMany(Slice::class);\r\n\t}\r\n}\r\n",
            $file->code(),
        );
    }

    public function test_arrays_keep_their_shape(): void
    {
        $file = new PhpClassFile(<<<'PHP'
            <?php
            class Bread
            {
                protected $onOneLine = ['name'];
                protected $empty = [];
                protected $oldStyle = array('name', );
                protected $withoutLastComma = [
                    'name',
                    'weight'
                ];
                protected $onlyComment = [
                    // nothing yet
                ];
                protected $calculated = self::NAMES;
                protected function casts()
                {
                    return [
                    ];
                }
            }
            PHP, 'Bread');

        foreach (['onOneLine', 'empty', 'oldStyle', 'withoutLastComma'] as $propertyName) {
            $this->assertTrue($file->addToArrayInProperty($propertyName, ['name' => "'name'", 'price' => "'price'", 'stock' => "'stock'"]));
        }

        $this->assertFalse($file->addToArrayInProperty('onlyComment', ['price' => "'price'"]));
        $this->assertFalse($file->addToArrayInProperty('calculated', ['price' => "'price'"]));
        $this->assertFalse($file->addToArrayInProperty('missing', ['price' => "'price'"]));
        $this->assertTrue($file->addToArrayInMethod('casts', ['price' => "'price' => 'integer'"]));

        $this->assertSame(<<<'PHP'
            <?php
            class Bread
            {
                protected $onOneLine = ['name', 'price', 'stock'];
                protected $empty = ['name', 'price', 'stock'];
                protected $oldStyle = array('name', 'price', 'stock', );
                protected $withoutLastComma = [
                    'name',
                    'weight',
                    'price',
                    'stock'
                ];
                protected $onlyComment = [
                    // nothing yet
                ];
                protected $calculated = self::NAMES;
                protected function casts()
                {
                    return [
                        'price' => 'integer',
                    ];
                }
            }
            PHP, $file->code());
    }

    public function test_an_import_never_changes_what_a_name_means(): void
    {
        $file = new PhpClassFile(<<<'PHP'
            <?php

            namespace Bakery;

            use Bakery\Tools\{Oven, Mixer as Blender};
            use Other\HasMany;
            use Shared\Zebra;

            class Bread {}
            PHP, 'Bakery\Bread');

        $this->assertSame('Oven', $file->importClass('Bakery\Tools\Oven'));
        $this->assertSame('Blender', $file->importClass('Bakery\Tools\Mixer'));
        $this->assertSame('\Laravel\HasMany', $file->importClass('Laravel\HasMany'));
        $this->assertSame('\Elsewhere\Bread', $file->importClass('Elsewhere\Bread'));
        $this->assertSame('Bread', $file->importClass('Bakery\Bread'));
        $this->assertSame('Slice', $file->importClass('Bakery\Slice'));
        $this->assertSame('Customer', $file->importClass('Shared\Customer'));
        $this->assertStringContainsString("use Other\HasMany;\nuse Shared\Customer;\nuse Shared\Zebra;\n\nclass", $file->code());
    }

    public function test_a_method_can_be_added_to_an_empty_class(): void
    {
        $file = new PhpClassFile("<?php\n\nclass Bread {}\n", 'Bread');
        $file->addMethod("public function weigh(): int\n{\n    return 1;\n}");

        $this->assertSame("<?php\n\nclass Bread {\n    public function weigh(): int\n    {\n        return 1;\n    }\n}\n", $file->code());
    }

    public function test_a_broken_file_is_explained(): void
    {
        $this->expectException(CodeChangeProblem::class);
        $this->expectExceptionMessage('The file of Bread could not be read');

        new PhpClassFile('<?php class Bread {', 'Bread');
    }
}

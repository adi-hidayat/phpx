<?php

declare(strict_types=1);

namespace Phpx\Parser;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Parses PHP source files into ASTs and extracts structural metadata.
 */
final class AstParser
{
    private Parser $parser;
    private NodeFinder $finder;

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
        $this->finder = new NodeFinder();
    }

    /**
     * @return array{
     *   valid: bool,
     *   error: ?string,
     *   namespaces: list<string>,
     *   imports: list<string>,
     *   classes: list<string>,
     *   interfaces: list<string>,
     *   traits: list<string>,
     *   enums: list<string>,
     *   functions: list<string>,
     *   attributes: list<string>,
     *   uses_reflection: bool,
     *   reflection_symbols: list<string>
     * }
     */
    public function parseSource(string $source): array
    {
        try {
            $stmts = $this->parser->parse($source) ?? [];
        } catch (Error $e) {
            return [
                'valid' => false,
                'error' => $e->getMessage(),
                'namespaces' => [],
                'imports' => [],
                'classes' => [],
                'interfaces' => [],
                'traits' => [],
                'enums' => [],
                'functions' => [],
                'attributes' => [],
                'uses_reflection' => false,
                'reflection_symbols' => [],
            ];
        }

        $namespaces = [];
        /** @var Namespace_ $ns */
        foreach ($this->finder->findInstanceOf($stmts, Namespace_::class) as $ns) {
            if ($ns->name !== null) {
                $namespaces[] = $ns->name->toString();
            }
        }

        $imports = [];
        /** @var Use_ $use */
        foreach ($this->finder->findInstanceOf($stmts, Use_::class) as $use) {
            foreach ($use->uses as $u) {
                $imports[] = $u->name->toString();
            }
        }

        $classes = [];
        /** @var Class_ $cls */
        foreach ($this->finder->findInstanceOf($stmts, Class_::class) as $cls) {
            if ($cls->name !== null) {
                $classes[] = $cls->name->toString();
            }
        }

        $interfaces = [];
        /** @var Interface_ $iface */
        foreach ($this->finder->findInstanceOf($stmts, Interface_::class) as $iface) {
            if ($iface->name !== null) {
                $interfaces[] = $iface->name->toString();
            }
        }

        $traits = [];
        /** @var Trait_ $tr */
        foreach ($this->finder->findInstanceOf($stmts, Trait_::class) as $tr) {
            if ($tr->name !== null) {
                $traits[] = $tr->name->toString();
            }
        }

        $enums = [];
        /** @var Enum_ $en */
        foreach ($this->finder->findInstanceOf($stmts, Enum_::class) as $en) {
            if ($en->name !== null) {
                $enums[] = $en->name->toString();
            }
        }

        $functions = [];
        /** @var Function_ $fn */
        foreach ($this->finder->findInstanceOf($stmts, Function_::class) as $fn) {
            $functions[] = $fn->name->toString();
        }

        $attributes = [];
        /** @var Node\AttributeGroup $attrGroup */
        foreach ($this->finder->findInstanceOf($stmts, Node\AttributeGroup::class) as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                $attributes[] = $attr->name->toString();
            }
        }

        $reflectionSymbols = $this->detectReflection($stmts);

        return [
            'valid' => true,
            'error' => null,
            'namespaces' => array_values(array_unique($namespaces)),
            'imports' => array_values(array_unique($imports)),
            'classes' => array_values(array_unique($classes)),
            'interfaces' => array_values(array_unique($interfaces)),
            'traits' => array_values(array_unique($traits)),
            'enums' => array_values(array_unique($enums)),
            'functions' => array_values(array_unique($functions)),
            'attributes' => array_values(array_unique($attributes)),
            'uses_reflection' => $reflectionSymbols !== [],
            'reflection_symbols' => $reflectionSymbols,
        ];
    }

    /**
     * @param list<Node\Stmt> $stmts
     * @return list<string>
     */
    private function detectReflection(array $stmts): array
    {
        $found = [];
        $reflectionFuncs = ['get_class_methods', 'get_object_vars', 'method_exists', 'property_exists', 'class_exists'];

        /** @var New_ $new */
        foreach ($this->finder->findInstanceOf($stmts, New_::class) as $new) {
            if ($new->class instanceof Name) {
                $name = $new->class->getLast();
                if (str_starts_with($name, 'Reflection')) {
                    $found[] = $name;
                }
            }
        }

        /** @var FuncCall $call */
        foreach ($this->finder->findInstanceOf($stmts, FuncCall::class) as $call) {
            if ($call->name instanceof Name) {
                $fn = strtolower($call->name->toString());
                if (in_array($fn, $reflectionFuncs, true)) {
                    $found[] = $fn;
                }
            }
        }

        return array_values(array_unique($found));
    }
}

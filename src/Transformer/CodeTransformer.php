<?php

declare(strict_types=1);

namespace Phpx\Transformer;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

/**
 * Transforms PHP source code (comment removal, whitespace normalization,
 * and safe local variable renaming) while preserving public APIs and
 * framework/reflection compatibility.
 */
final class CodeTransformer
{
    /** @var list<string> */
    private const RESERVED_VARS = [
        'this', 'GLOBALS', '_SERVER', '_GET', '_POST', '_FILES',
        '_COOKIE', '_SESSION', '_REQUEST', '_ENV', 'php_errormsg',
        'http_response_header', 'argc', 'argv',
    ];

    private Parser $parser;
    private Standard $printer;
    private NodeFinder $finder;

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
        $this->printer = new Standard();
        $this->finder = new NodeFinder();
    }

    public function transform(string $source, bool $renameLocalVars = true): string
    {
        $stmts = $this->parser->parse($source);
        if ($stmts === null) {
            return $source;
        }

        // Strip comments on all nodes
        $stripComments = new NodeTraverser();
        $stripComments->addVisitor(new class extends NodeVisitorAbstract {
            public function enterNode(Node $node): ?Node
            {
                $node->setAttribute('comments', []);
                return null;
            }
        });
        $stmts = $stripComments->traverse($stmts);

        if ($renameLocalVars) {
            $stmts = $this->renameLocalVariables($stmts);
        }

        $output = $this->printer->prettyPrintFile($stmts) . "\n";

        // Validate transformed output re-parses cleanly
        $this->parser->parse($output);

        return $output;
    }

    /**
     * @param list<Node\Stmt> $stmts
     * @return list<Node\Stmt>
     */
    private function renameLocalVariables(array $stmts): array
    {
        $traverser = new NodeTraverser();
        $finder = $this->finder;

        $traverser->addVisitor(new class($finder) extends NodeVisitorAbstract {
            public function __construct(private NodeFinder $finder)
            {
            }

            public function enterNode(Node $node): ?Node
            {
                if (!$node instanceof ClassMethod && !$node instanceof Function_) {
                    return null;
                }
                if ($node->stmts === null) {
                    return null;
                }

                // Skip functions using compact(), extract(), get_defined_vars(), or dynamic $$var
                $hasDynamicVar = $this->finder->findFirst($node->stmts, static function (Node $n): bool {
                    if ($n instanceof Variable && !is_string($n->name)) {
                        return true;
                    }
                    if ($n instanceof FuncCall && $n->name instanceof Name) {
                        $fn = strtolower($n->name->toString());
                        return in_array($fn, ['compact', 'extract', 'get_defined_vars'], true);
                    }
                    return false;
                });

                if ($hasDynamicVar !== null) {
                    return null;
                }

                // Preserve parameter names (for PHP 8 named arguments & reflection)
                $skipNames = CodeTransformer::getReservedVars();
                foreach ($node->params as $param) {
                    if ($param->var instanceof Variable && is_string($param->var->name)) {
                        $skipNames[] = $param->var->name;
                    }
                }

                $map = [];
                $counter = 0;

                $inner = new NodeTraverser();
                $inner->addVisitor(new class($skipNames, $map, $counter) extends NodeVisitorAbstract {
                    /** @param list<string> $skipNames */
                    public function __construct(
                        private array $skipNames,
                        private array &$map,
                        private int &$counter
                    ) {
                    }

                    public function enterNode(Node $n): ?Node
                    {
                        if ($n instanceof Variable && is_string($n->name)) {
                            if (in_array($n->name, $this->skipNames, true)) {
                                return null;
                            }
                            if (!isset($this->map[$n->name])) {
                                $this->map[$n->name] = '_v' . $this->counter++;
                            }
                            $n->name = $this->map[$n->name];
                        }
                        return null;
                    }
                });

                $node->stmts = $inner->traverse($node->stmts);
                return $node;
            }
        });

        return $traverser->traverse($stmts);
    }

    /**
     * @return list<string>
     */
    public static function getReservedVars(): array
    {
        return self::RESERVED_VARS;
    }
}

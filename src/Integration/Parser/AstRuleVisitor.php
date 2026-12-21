<?php

declare(strict_types=1);

namespace KaririCode\Cli\Integration\Parser;

use KaririCode\Parser\Contract\NodeVisitor;
use KaririCode\Parser\Core\AST\Decl\ClassConstantNode;
use KaririCode\Parser\Core\AST\Decl\ClassNode;
use KaririCode\Parser\Core\AST\Decl\EnumNode;
use KaririCode\Parser\Core\AST\Decl\MethodNode;
use KaririCode\Parser\Core\AST\Expr\LiteralNode;
use KaririCode\Parser\Core\AST\Node;
use KaririCode\Parser\Core\AST\Stmt\BlockNode;
use KaririCode\Parser\Core\AST\Stmt\DeclareNode;
use KaririCode\Parser\Enum\TokenKind;
use KaririCode\Parser\Enum\Visibility;

/**
 * Collects structural findings from a single PHP syntax tree.
 *
 * Preconditions: traversal begins at the parser's root block.
 * Thread-safety: a fresh visitor is allocated for each file.
 * Side effects: accumulates local findings; leaves the tree unchanged.
 *
 * Example:
 *   (new NodeTraverser())->addVisitor($visitor)->traverse($tree);
 *
 * References: ADR-004, SPEC-001 §7.
 * @see https://github.com/KaririCode-PHP/parser
 * @internal
 */
final class AstRuleVisitor implements NodeVisitor
{
    /** @var list<array{code: string, severity: string, file: string, line: string, message: string}> */
    private array $rows = [];

    private int $namedClasses = 0;

    private bool $atRoot = true;

    public function __construct(private readonly string $file) {}

    #[\Override]
    public function enterNode(Node $node): ?Node
    {
        if ($this->atRoot && $node instanceof BlockNode) {
            $this->atRoot = false;
            $this->checkStrictTypes($node);
        }

        match (true) {
            $node instanceof ClassNode         => $this->checkClass($node),
            $node instanceof EnumNode          => $this->checkEnum($node),
            $node instanceof ClassConstantNode => $this->checkConstant($node),
            $node instanceof MethodNode        => $this->checkMethod($node),
            default                            => null,
        };

        return null;
    }

    #[\Override]
    public function leaveNode(Node $node): ?Node
    {
        return null;
    }

    /** @return list<array{code: string, severity: string, file: string, line: string, message: string}> */
    public function findings(): array
    {
        return $this->rows;
    }

    private function checkStrictTypes(BlockNode $node): void
    {
        $first = $node->statements()[0] ?? null;
        if (!$this->declaresStrictTypes($first)) {
            $this->add(code: 'V01', message: 'Missing declare(strict_types=1) as the first statement', line: 1, severity: 'P0');
        }
    }

    private function declaresStrictTypes(?Node $node): bool
    {
        if (!$node instanceof DeclareNode || $node->hasBody()) {
            return false;
        }

        $value = $node->directives()['strict_types'] ?? null;

        if (!$value instanceof LiteralNode || $value->literalKind() !== TokenKind::LiteralInteger) {
            return false;
        }

        $literal = str_replace('_', '', $value->value());
        $integer = str_starts_with(strtolower($literal), '0o') ? intval(substr($literal, 2), 8) : intval($literal, 0);

        return $integer === 1;
    }

    private function checkClass(ClassNode $node): void
    {
        if (!$node->isAnonymous() && ++$this->namedClasses === 2) {
            $this->add(code: 'V09', message: 'More than one class in one file', line: $node->span()->start->line);
        }
    }

    private function checkEnum(EnumNode $node): void
    {
        if ($node->scalarType() !== null) {
            $this->add(code: 'V03', message: 'Backed enum: document the external contract that needs the backing (E-003)', line: $node->span()->start->line);
        }
    }

    private function checkConstant(ClassConstantNode $node): void
    {
        if ($node->type() === null) {
            $this->add(code: 'V11', message: 'Untyped class constant', line: $node->span()->start->line);
        }
    }

    private function checkMethod(MethodNode $node): void
    {
        if ($node->visibility() === Visibility::Public && $node->params() === [] && preg_match('/\Aget[A-Z]/', $node->name()) === 1) {
            $this->add(code: 'V13', message: 'Getter method; expose a property instead', line: $node->span()->start->line);
        }
    }

    private function add(string $code, string $message, int $line, string $severity = 'P1'): void
    {
        $this->rows[] = ['code' => $code, 'severity' => $severity, 'file' => $this->file, 'line' => (string) $line, 'message' => $message];
    }
}

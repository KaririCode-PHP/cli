<?php

declare(strict_types=1);

namespace KaririCode\Cli\Integration\Parser;

use KaririCode\Parser\Contract\NodeVisitor;
use KaririCode\Parser\Core\AST\Decl\ClassConstantNode;
use KaririCode\Parser\Core\AST\Decl\ClassNode;
use KaririCode\Parser\Core\AST\Decl\EnumNode;
use KaririCode\Parser\Core\AST\Decl\InterfaceNode;
use KaririCode\Parser\Core\AST\Decl\MethodNode;
use KaririCode\Parser\Core\AST\Decl\NamespaceNode;
use KaririCode\Parser\Core\AST\Decl\ParamNode;
use KaririCode\Parser\Core\AST\Decl\PropertyNode;
use KaririCode\Parser\Core\AST\Decl\TraitNode;
use KaririCode\Parser\Core\AST\Decl\TypeNode;
use KaririCode\Parser\Core\AST\Expr\FunctionCallNode;
use KaririCode\Parser\Core\AST\Expr\LiteralNode;
use KaririCode\Parser\Core\AST\Expr\NamedArgumentNode;
use KaririCode\Parser\Core\AST\Expr\NameNode;
use KaririCode\Parser\Core\AST\Expr\NewNode;
use KaririCode\Parser\Core\AST\Node;
use KaririCode\Parser\Core\AST\Stmt\BlockNode;
use KaririCode\Parser\Core\AST\Stmt\DeclareNode;
use KaririCode\Parser\Core\AST\Stmt\ThrowNode;
use KaririCode\Parser\Enum\TokenKind;
use KaririCode\Parser\Enum\Visibility;
use KaririCode\Parser\ValueObject\Comment;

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
    private const array DOC_LABELS = ['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example:', 'References:'];

    /** @var list<array{code: string, severity: string, file: string, line: string, message: string}> */
    private array $rows = [];

    private int $namedClasses = 0;

    private bool $atRoot = true;

    private ?string $namespace = null;

    private int $domainTypes = 0;

    public function __construct(
        private readonly string $file,
        private readonly ?string $domainNamespace = null,
        private readonly string $source = '',
    ) {}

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
            $node instanceof ParamNode         => $this->checkParameter($node),
            default                            => null,
        };
        if ($node instanceof ThrowNode) {
            $this->checkThrow($node);
        } elseif ($node instanceof FunctionCallNode) {
            $this->checkPattern($node);
        }
        $this->checkDocumentation($node);
        $this->checkDomainScope($node);

        return null;
    }

    #[\Override]
    public function leaveNode(Node $node): ?Node
    {
        // An unbraced namespace has no children in the AST: following siblings
        // stay in it until the next namespace. A braced namespace ends here.
        if ($node instanceof NamespaceNode && ($this->source[$node->span()->endOffset - 1] ?? null) === '}') {
            $this->namespace = null;
        }

        return null;
    }

    public function domainTypes(): int
    {
        return $this->domainTypes;
    }

    private function checkDomainScope(Node $node): void
    {
        if ($this->domainNamespace === null) {
            return;
        }
        if ($node instanceof NamespaceNode) {
            $this->namespace = $node->name();

            return;
        }
        if ($this->matchesDomain() && ($node instanceof ClassNode || $node instanceof EnumNode || $node instanceof InterfaceNode || $node instanceof TraitNode)) {
            $this->checkDeclaredDomainType($node);
        }
    }

    private function matchesDomain(): bool
    {
        if ($this->namespace === null || $this->domainNamespace === null) {
            return false;
        }

        $domain = strtolower($this->domainNamespace);
        $actual = strtolower($this->namespace);

        return $actual === $domain || str_starts_with($actual, $domain . '\\');
    }

    private function checkDeclaredDomainType(ClassNode|EnumNode|InterfaceNode|TraitNode $type): void
    {
        if ($type instanceof ClassNode && $type->isAnonymous()) {
            return;
        }

        ++$this->domainTypes;
        foreach ($type->members() as $member) {
            if ($member instanceof MethodNode && $member->visibility() === Visibility::Public) {
                $this->checkConversions($member);
            }
        }
    }

    /** @return list<array{code: string, severity: string, file: string, line: string, message: string}> */
    public function findings(): array
    {
        return $this->rows;
    }

    public function checkMarkers(string $source): void
    {
        foreach (\PhpToken::tokenize($source) as $token) {
            if ($token->id === T_COMMENT && str_starts_with($token->text, '// ──') && mb_strlen(rtrim($token->text)) !== 72) {
                $this->add(code: 'V17', message: 'Section marker is not 72 columns', line: $token->line);
            }
        }
    }

    private function checkThrow(ThrowNode $node): void
    {
        $expression = $node->expression();
        $class      = $expression instanceof NewNode ? $expression->class_() : null;
        if (!$class instanceof NameNode) {
            return;
        }

        $name = strtolower(ltrim($class->name(), '\\'));
        if (in_array($name, ['exception', 'errorexception', 'runtimeexception', 'logicexception', 'invalidargumentexception', 'domainexception', 'unexpectedvalueexception'], true)) {
            $this->add(code: 'V16', message: 'Review generic exception ' . $class->name(), line: $node->span()->start->line);
        }
    }

    private function checkPattern(FunctionCallNode $node): void
    {
        $callee = $node->callee();
        if (!$callee instanceof NameNode || !str_starts_with(strtolower(ltrim($callee->name(), '\\')), 'preg_')) {
            return;
        }

        $argument = $this->patternArgument($node);
        if (!$argument instanceof LiteralNode) {
            return;
        }

        $pattern = substr($argument->value(), 1, -1);
        if (preg_match('/\A([\/~#%!@]).*(?<!\\\\)\$\1(?![a-z]*m)[a-z]*\z/is', $pattern) === 1) {
            $this->add(code: 'V12', message: 'Regex anchored with $ instead of \z', line: $argument->span()->start->line);
        }
    }

    private function patternArgument(FunctionCallNode $node): ?Node
    {
        foreach ($node->arguments() as $index => $argument) {
            if ($argument instanceof NamedArgumentNode) {
                if ($argument->name() === 'pattern') {
                    return $argument->value();
                }
            } elseif ($index === 0) {
                return $argument;
            }
        }

        return null;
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
        if ($node->isReadonly()) {
            foreach ($node->members() as $member) {
                if ($member instanceof PropertyNode && $member->hooks() !== []) {
                    $this->add(code: 'V14', message: 'Property hook in a readonly class (E-040)', line: $member->span()->start->line, severity: 'P0');
                }
            }
        }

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
        if ($node->visibility() !== Visibility::Public) {
            return;
        }

        if ($this->domainNamespace === null) {
            $this->checkConversions($node);
        }
        if ($node->params() === [] && preg_match('/\Aget[A-Z]/', $node->name()) === 1) {
            $this->add(code: 'V13', message: 'Getter method; expose a property instead', line: $node->span()->start->line);
        }
    }

    private function checkConversions(MethodNode $node): void
    {
        if (strtolower($node->name()) === 'jsonserialize') {
            $this->add(code: 'V07', message: 'Review public jsonSerialize() on a potential domain type (E-001)', line: $node->span()->start->line);
        }

        $code = match (strtolower($node->name())) {
            'toarray'   => 'V04a',
            'fromarray' => 'V04b',
            default     => null,
        };
        if ($code !== null) {
            $this->add(code: $code, message: $node->name() . '() on a potential domain type (E-001)', line: $node->span()->start->line, severity: 'P0');
        }
    }

    private function checkParameter(ParamNode $node): void
    {
        if ($this->hasObjectType($node->type())) {
            $this->add(code: 'V18', message: 'object-typed parameter; couple through kariricode/contract or a PSR (Spec V4.3.3 §31)', line: $node->span()->start->line);
        }
    }

    private function hasObjectType(?Node $node): bool
    {
        if (!$node instanceof TypeNode) {
            return false;
        }
        if (strtolower($node->name()) === 'object') {
            return true;
        }

        return array_any($node->parts(), $this->hasObjectType(...));
    }

    private function checkDocumentation(Node $node): void
    {
        $doc    = $node->docComment();
        $labels = $doc === null ? [] : $this->inspectDocComment($doc);
        if (!$this->isNamedType($node)) {
            return;
        }

        $missing = array_diff(self::DOC_LABELS, $labels);
        if ($missing !== []) {
            $message = 'Type docblock lacks ' . implode(', ', $missing) . ' (Spec V4.3.3 §17)';
            $this->add(code: 'V15', message: $message, line: $node->span()->start->line);
        }
    }

    private function isNamedType(Node $node): bool
    {
        return match (true) {
            $node instanceof ClassNode                                                            => !$node->isAnonymous(),
            $node instanceof EnumNode, $node instanceof InterfaceNode, $node instanceof TraitNode => true,
            default                                                                               => false,
        };
    }

    /** @return list<string> */
    private function inspectDocComment(Comment $doc): array
    {
        $labels = [];
        foreach ($this->docParagraphs($doc) as $line => $paragraph) {
            if (preg_match('/\A@(?:package|author|license|since|copyright|category|version)\b/', $paragraph) === 1) {
                $this->add(code: 'V10', message: 'Boilerplate docblock tag (Spec V4.3.3 §17)', line: $line);
            }

            $name = strstr($paragraph, ':', true);
            if ($name !== false) {
                $labels[] = $name . ':';
            }
        }

        return $labels;
    }

    /** @return iterable<int, string> */
    private function docParagraphs(Comment $doc): iterable
    {
        $fence = null;
        foreach (explode("\n", $doc->text) as $offset => $raw) {
            $text      = ltrim($raw);
            $paragraph = $offset === 0 ? ltrim(substr($text, 3)) : ltrim(ltrim($text, '*'));
            if (preg_match('/\A(`{3,}|~{3,})/', $paragraph, $match) === 1) {
                $fence = $this->nextFence(fence: $fence, marker: $match[1], paragraph: trim($paragraph));
                continue;
            }

            if ($fence === null) {
                yield $doc->line + $offset => $paragraph;
            }
        }
    }

    private function nextFence(?string $fence, string $marker, string $paragraph): ?string
    {
        if ($fence === null) {
            return $marker;
        }

        return str_starts_with($marker, $fence) && $marker === $paragraph ? null : $fence;
    }


    private function add(string $code, string $message, int $line, string $severity = 'P1'): void
    {
        $this->rows[] = ['code' => $code, 'severity' => $severity, 'file' => $this->file, 'line' => (string) $line, 'message' => $message];
    }
}

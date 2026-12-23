<?php

declare(strict_types=1);

namespace Ecs\Fixer\Text;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;

/**
 * Replace em-dashes (U+2014) with ASCII hyphens in comments, PHPDoc, string literals and inline
 * HTML. Slovak style uses short dashes; this auto-fixes them on every `ecs --fix` (pre-commit),
 * so em-dashes never need a manual sweep again.
 *
 * En-dashes (U+2013) are intentionally LEFT INTACT: they are often part of real data (company
 * names from business registries, imported CSV filenames) where rewriting the dash corrupts the
 * value. The dash characters are referenced via \u{...} escapes so this file stays dash-clean
 * itself (it is excluded from ECS, so it would not auto-fix).
 */
final class EmDashToHyphenFixer implements FixerInterface
{
	private const string EM_DASH = "\u{2014}";

	/** @var list<int> token kinds carrying display/comment text (not code structure) */
	private const array TARGET_KINDS = [
		T_COMMENT,
		T_DOC_COMMENT,
		T_CONSTANT_ENCAPSED_STRING,
		T_ENCAPSED_AND_WHITESPACE,
		T_INLINE_HTML,
	];


	public function getName(): string
	{
		return 'Ciki/em_dash_to_hyphen';
	}


	public function getDefinition(): FixerDefinitionInterface
	{
		return new FixerDefinition(
			'Em-dashes (U+2014) are replaced with ASCII hyphens in comments, PHPDoc, strings and inline HTML; en-dashes (U+2013) are left intact.',
			[new CodeSample("<?php\n// done \u{2014} see notes\n\$label = 'Total \u{2014} net';\n")],
		);
	}


	public function getPriority(): int
	{
		return 0;
	}


	public function isCandidate(Tokens $tokens): bool
	{
		return $tokens->isAnyTokenKindsFound(self::TARGET_KINDS);
	}


	public function isRisky(): bool
	{
		// Rewrites T_CONSTANT_ENCAPSED_STRING / T_ENCAPSED_AND_WHITESPACE, i.e. runtime string values
		// - by PhpCsFixer's definition that makes it risky. ECS applies it regardless (it does not gate
		// on isRisky), so the pre-commit auto-fix is unaffected; the flag just states the truth.
		return true;
	}


	public function supports(SplFileInfo $file): bool
	{
		return true;
	}


	public function fix(SplFileInfo $file, Tokens $tokens): void
	{
		foreach ($tokens as $index => $token) {
			if (!$token->isGivenKind(self::TARGET_KINDS)) {
				continue;
			}

			$content = $token->getContent();
			if (!str_contains($content, self::EM_DASH)) {
				continue;
			}

			$tokens[$index] = new Token([$token->getId(), str_replace(self::EM_DASH, '-', $content)]);
		}
	}
}

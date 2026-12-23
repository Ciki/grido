<?php

declare(strict_types=1);

use Ecs\Fixer\ClassNotation\ClassAttributesSeparationFixer;
use Ecs\Fixer\Text\EmDashToHyphenFixer;
use PhpCsFixer\Fixer\Basic\SingleLineEmptyBodyFixer;
use PhpCsFixer\Fixer\ClassNotation\OrderedClassElementsFixer;
use PhpCsFixer\Fixer\ControlStructure\NoSuperfluousElseifFixer;
use PhpCsFixer\Fixer\ControlStructure\TrailingCommaInMultilineFixer;
use PhpCsFixer\Fixer\FunctionNotation\FunctionDeclarationFixer;
use PhpCsFixer\Fixer\Operator\NotOperatorWithSuccessorSpaceFixer;
use PhpCsFixer\Fixer\Phpdoc\GeneralPhpdocAnnotationRemoveFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocLineSpanFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocNoAliasTagFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocVarWithoutNameFixer;
use PhpCsFixer\Fixer\Whitespace\NoExtraBlankLinesFixer;
use Symplify\CodingStandard\Fixer\LineLength\LineLengthFixer;
use Symplify\CodingStandard\Fixer\Spacing\MethodChainingNewlineFixer;
// use PhpCsFixer\Fixer\Import\NoUnusedImportsFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;
use Symplify\EasyCodingStandard\ValueObject\Option;
use Symplify\EasyCodingStandard\ValueObject\Set\SetList;

require_once __DIR__ . '/libs/Ecs/Fixer/ClassNotation/ClassAttributesSeparationFixer.php';
require_once __DIR__ . '/libs/Ecs/Fixer/Text/EmDashToHyphenFixer.php';

// https://github.com/easy-coding-standard/easy-coding-standard#configuration
return ECSConfig::configure()
	->withParallel()

	// alternative to CLI arguments, easier to maintain and extend
	->withPaths([
		__DIR__ . '/src',
	])

	// configure cache paths & namespace - useful for Gitlab CI caching, where getcwd() produces always different path
	// [default: sys_get_temp_dir() . '/_changed_files_detector_tests']
	->withCache(__DIR__ . '/temp/.ecs_cache')

	// [default: spaces, PHP_EOL]
	->withSpacing(indentation: Option::INDENTATION_TAB)

	// custom rewrites of sets
	->withSkip([
		// keep single-line doc-comments intact -> do not convert to block phpDocs
		PhpdocLineSpanFixer::class,

		// keep @property-read / @property-write (read-only magic properties) and @link
		PhpdocNoAliasTagFixer::class,

		// keeps "} elseif" after an early exit: comments describing the next branch sit above it
		NoSuperfluousElseifFixer::class,

		// do not use till https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/issues/6981 is solved
		LineLengthFixer::class,

		// disabled as this breaks layout more often than helps
		MethodChainingNewlineFixer::class,

		// disable from preset
		OrderedClassElementsFixer::class,
		PhpCsFixer\Fixer\ClassNotation\ClassAttributesSeparationFixer::class, // disable the original, use our customized version
		NotOperatorWithSuccessorSpaceFixer::class,

		// strips the parameter names out of callable types in @var (callable(mixed $id) -> callable(mixed))
		PhpdocVarWithoutNameFixer::class => [
			__DIR__ . '/src/Components/Actions/Event.php',
			__DIR__ . '/src/Components/Columns/Editable.php',
			__DIR__ . '/src/Grid.php',
		],
		// PhpCsFixer\Fixer\Phpdoc\NoSuperfluousPhpdocTagsFixer::class,
	])

	// full sets; the former symplify set's rules are part of ARRAY, CLEAN_CODE, DOCBLOCK and SPACES
	->withSets([
		SetList::ARRAY,
		SetList::CLEAN_CODE,
		SetList::COMMENTS,
		SetList::CONTROL_STRUCTURES,
		SetList::DOCBLOCK,
		SetList::NAMESPACES,
		SetList::PSR_12,
		SetList::SPACES,
	])

	->withRules([
		SingleLineEmptyBodyFixer::class,
		EmDashToHyphenFixer::class,
	])
	->withConfiguredRule(FunctionDeclarationFixer::class, [
		'closure_fn_spacing' => 'none', // fn ($x) -> fn($x)
	])
	->withConfiguredRule(TrailingCommaInMultilineFixer::class, [
		'elements' => ['arguments', 'arrays', 'match', 'parameters'],
	])
	// override default from SetList::SPACES so that this fixer does NOT remove extra blank lines between code blocks added by custom ClassAttributesSeparationFixer
	->withConfiguredRule(NoExtraBlankLinesFixer::class, [
		'tokens' => [/* 'break', 'case', 'throw', */ 'continue', 'default', 'return', 'switch', 'use', 'use_trait'],
	])
	->withConfiguredRule(ClassAttributesSeparationFixer::class, [
		'elements' => [
			// 'const' => ClassAttributesSeparationFixer::SPACING_ONE,
			'const' => 'only_if_meta',
			// 'trait_import' => ClassAttributesSeparationFixer::SPACING_ONE,
			'trait_import' => 'only_if_meta',
			// 'trait_import' => 'none',
			'property' => ClassAttributesSeparationFixer::SPACING_ONE,
			'method' => ClassAttributesSeparationFixer::SPACING_TWO,
		],
	])
	// keep @throws
	->withConfiguredRule(GeneralPhpdocAnnotationRemoveFixer::class, [
		'annotations' => [/* 'throws', */ 'author', 'package', 'group', 'covers', 'category'],
	]);

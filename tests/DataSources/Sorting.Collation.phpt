<?php

/**
 * Test: sorting strings by the collation of a locale, and columns with replacements by the text they show.
 * Run: vendor/bin/tester tests/DataSources/Sorting.Collation.phpt
 *
 * The array source compared strings byte by byte (a letter with a diacritic after Z), and a column with replacements
 * sorted by its values (the ids) in every data source, not by the names it shows.
 */

declare(strict_types=1);

use Collator;
use Dibi\Connection;
use Grido\DataSources\ArraySource;
use Grido\DataSources\DibiFluent;
use Grido\DataSources\KeyOrder;
use Grido\Grid;
use Grido\Tests\Helper;
use Grido\Translations\FileTranslator;
use Locale;
use Nette\Utils\Html;
use Tester\Assert;

// not tests/bootstrap.php: its own test() takes no description
require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../stubs.php';

Tester\Environment::setup();
Tester\Environment::setupFunctions();
date_default_timezone_set('Europe/Bratislava');
define('TEMP_DIR', __DIR__ . '/../tmp/' . getmypid());
@mkdir(TEMP_DIR, 0777, true); // @ - the directory may already exist


/**
 * @param array<string, string|KeyOrder> $sorting
 * @return list<mixed> the values of the column 'v' in the sorted order
 */
function sorted(array $rows, array $sorting): array
{
	$source = (new ArraySource($rows))->setLocale('sk_SK');
	$source->sort($sorting);
	return array_column($source->getData(), 'v');
}


test('strings sort by the collation of the locale, numbers and nulls as before', function (): void {
	$rows = array_map(fn(?string $v): array => ['v' => $v], ['Zuzana', 'Čestmír', 'adam', 'Cyril', null, 'Ábel']);
	Assert::same([null, 'Ábel', 'adam', 'Cyril', 'Čestmír', 'Zuzana'], sorted($rows, ['v' => 'ASC']));
	Assert::same(['Zuzana', 'Čestmír', 'Cyril', 'adam', 'Ábel', null], sorted($rows, ['v' => 'DESC']));
	Assert::same(['2', '10'], sorted([['v' => '10'], ['v' => '2']], ['v' => 'ASC']), 'numeric strings as numbers');
});


test('the suggestions sort by the collation of the locale', function (): void {
	$source = (new ArraySource([['c' => 'Žilina'], ['c' => 'Čadca'], ['c' => 'Zvolen']]))->setLocale('sk_SK');
	Assert::same(['Čadca', 'Zvolen', 'Žilina'], $source->suggest('c', [], 10));
});


test('a key order sorts the listed values first, the others after them by themselves', function (): void {
	$rows = array_map(fn(?int $v): array => ['v' => $v], [1, 2, 3, 4, null, 5]);
	Assert::same([3, 1, null, 2, 4, 5], sorted($rows, ['v' => new KeyOrder([3, 1])]));
	Assert::same([5, 4, 2, null, 1, 3], sorted($rows, ['v' => new KeyOrder([3, 1], descending: true)]));
	// the keys are PHP array keys: a bool is 0 / 1, null is ''
	$flags = [['v' => true], ['v' => null], ['v' => false]];
	Assert::same([true, false, null], sorted($flags, ['v' => new KeyOrder([1, 0, ''])]));
});


test('a column with replacements sorts by the text it shows', function (): void {
	$grid = Helper::attachedGrid();
	$collator = new Collator('sk_SK');
	$column = $grid->addColumnText('status', 'Status')
		->setReplacement([4 => 'Nová', 1 => 'V riešení', 2 => 'Dokončená', 3 => 'Čaká'], false);
	Assert::same([3, 2, 4, 1], $column->getReplacementOrder($collator));

	// translated first when the replacements are translated
	$grid->translator = new FileTranslator('cs', ['first' => 'Zeta', 'second' => 'Alfa']);
	$translated = $grid->addColumnText('translated', 'Translated')->setReplacement(['a' => 'first', 'b' => 'second']);
	Assert::same(['b', 'a'], $translated->getReplacementOrder($collator));

	// an icon sorts by its text
	$icons = $grid->addColumnText('icons', 'Icons')
		->setReplacement([1 => Html::el('b')->setText('Yes'), 0 => Html::el('b')->setText('No')]);
	Assert::same([0, 1], $icons->getReplacementOrder($collator));

	// an escaped name sorts by the text it shows (A<B before A>B), not by its entities (A&gt;B before A&lt;B)
	$names = $grid->addColumnText('names', 'Names')
		->setReplacement([
			5 => Html::el()->setText('A>B'),
			6 => Html::el()->setText('A<B'),
			7 => Html::el()->setText('Čestmír'),
		]);
	Assert::same([6, 5, 7], $names->getReplacementOrder($collator));

	// a replacement printed as text sorts by the text as it is - no markup to strip, no entities to decode
	$texts = $grid->addColumnText('texts', 'Texts')
		->setReplacement([1 => 'Bo<b>Z', 2 => 'BoA', 3 => 'Ann &lt;Zed&gt;', 4 => 'Ann &a'], false, true);
	Assert::same([4, 3, 1, 2], $texts->getReplacementOrder($collator));
});


test('a column sorts by its values without replacements or with a %value pattern', function (): void {
	$grid = Helper::attachedGrid();
	$collator = new Collator('sk_SK');
	Assert::null($grid->addColumnText('plain', 'Plain')->getReplacementOrder($collator));
	Assert::null($grid->addColumnText('pattern', 'Pattern')->setReplacement(['km' => '%value km'])->getReplacementOrder($collator));
});


test('an array model suggests in the locale of the grid, set before or after the model', function (): void {
	$rows = [['v' => 'hb'], ['v' => 'cha'], ['v' => 'ca']];
	$default = Locale::getDefault();
	Locale::setDefault('en_US');
	try {
		// Slovak sorts "ch" after "h", English between "cg" and "ci"
		$before = Helper::attachedGrid()->setSortLocale('sk_SK')->setModel($rows);
		Assert::same(['ca', 'hb', 'cha'], $before->getModel()->suggest('v', [], 10));
		$after = Helper::attachedGrid()->setModel($rows)->setSortLocale('sk_SK');
		Assert::same(['ca', 'hb', 'cha'], $after->getModel()->suggest('v', [], 10));
		Assert::same(['ca', 'cha', 'hb'], Helper::attachedGrid()->setModel($rows)->getModel()->suggest('v', [], 10));
	} finally {
		Locale::setDefault($default);
	}
});


test('the grid sorts an array model by the replaced text in its locale', function (): void {
	$rows = [
		['id' => 1, 'status' => 4],
		['id' => 2, 'status' => 1],
		['id' => 3, 'status' => 3],
		['id' => 4, 'status' => 2],
	];
	Helper::grid(function (Grid $grid) use ($rows): void {
		$grid->setModel($rows);
		$grid->setSortLocale('sk_SK');
		$grid->addColumnText('status', 'Status')
			->setReplacement([4 => 'Nová', 1 => 'V riešení', 2 => 'Dokončená', 3 => 'Čaká'], false)
			->setSortable();
	});

	Helper::request(['grid-sort' => ['status' => 'asc']]);
	Assert::same([3, 4, 1, 2], array_column(Helper::$grid->getData(false), 'id'));
	Helper::request(['grid-sort' => ['status' => 'desc']]);
	Assert::same([2, 1, 4, 3], array_column(Helper::$grid->getData(false), 'id'));
});


test('the grid sorts a dibi model with replacements by its values', function (): void {
	$connection = new Connection(['driver' => 'sqlite3', 'database' => ':memory:']);
	$connection->query('CREATE TABLE t (id INTEGER, status INTEGER)');
	$fluent = $connection->select('*')->from('t');
	Helper::grid(function (Grid $grid) use ($fluent): void {
		$grid->setModel(new DibiFluent($fluent));
		$grid->addColumnText('status', 'Status')
			->setReplacement([4 => 'Nová', 1 => 'Čaká'], false)
			->setSortable();
	});

	Helper::request(['grid-sort' => ['status' => 'desc']]);
	Helper::$grid->render();
	Assert::contains('ORDER BY [status] DESC', (string) $fluent);
});

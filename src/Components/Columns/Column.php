<?php

declare(strict_types=1);

/**
 * This file is part of the Grido (http://grido.bugyik.cz)
 *
 * Copyright (c) 2011 Petr Bugyík (http://petr.bugyik.cz)
 *
 * For the full copyright and license information, please view
 * the file LICENSE.md that was distributed with this source code.
 */

namespace Grido\Components\Columns;

use Closure;
use Collator;
use Grido\Components\Component;
use Grido\Components\Filters\Check;
use Grido\Components\Filters\Custom;
use Grido\Components\Filters\Date;
use Grido\Components\Filters\DateRange;
use Grido\Components\Filters\Number;
use Grido\Components\Filters\Select;
use Grido\Components\Filters\Text;
use Grido\Exception;
use Grido\Grid;
use Grido\Helpers;
use Latte\Runtime\HtmlHelpers;
use Nette\Forms\Control;
use Nette\Utils\Html;
use Override;

/**
 * Column grid.
 *
 * @property-read string $sort
 * @property-read Html $cellPrototype
 * @property-read Html $headerPrototype
 * @property-write ?callable $cellCallback
 * @property-write string $defaultSorting
 * @property mixed $customRender
 * @property-write array $customRenderVariables
 * @property-write ?callable $customRenderExport
 * @property-write array $replacements
 * @property-write bool $sortable
 * @property string $column
 */
abstract class Column extends Component
{
	final public const string ID = 'columns';
	final public const string VALUE_IDENTIFIER = '%value';
	final public const string ORDER_ASC = 'asc';
	final public const string ORDER_DESC = 'desc';

	protected ?string $sort = null;

	protected ?string $column = null;

	// <td> html tag
	protected ?Html $cellPrototype = null;

	/** @var ?callable returns td html element; function($row, Html) */
	protected $cellCallback;

	// <th> html tag
	protected ?Html $headerPrototype = null;

	protected mixed $customRender = null;

	protected array $customRenderVariables = [];

	protected ?Closure $customRenderExport = null;

	protected bool $sortable = false;

	// of arrays('pattern' => 'replacement')
	protected array $replacements = [];

	protected bool $translateReplacements = true;

	/** @var array<int|string, true> the keys of the replacements printed as text */
	protected array $escapedReplacements = [];


	public function __construct(Grid $grid, string $name, string $label)
	{
		$this->addComponentToGrid($grid, Helpers::formatColumnName($name));

		$this->type = static::class;
		$this->label = $label;
	}


	public function setSortable(bool $sortable = true): static
	{
		$this->sortable = (bool) $sortable;
		return $this;
	}


	/**
	 * A cell prints a string replacement as HTML; $escape prints the replacements of this call as text - names from an
	 * outside source - in the cell, the export and the sorting alike. An Html replacement (an icon) is printed as it is
	 * either way. $translate applies to all the column's replacements, the last call's value wins.
	 * @param array $replacement array('pattern' => 'replacement')
	 */
	public function setReplacement(array $replacement, bool $translate = true, bool $escape = false): static
	{
		if ($escape) {
			$this->escapedReplacements += array_fill_keys(array_keys(array_diff_key($replacement, $this->replacements)), true);
		}
		$this->replacements += $replacement;
		$this->translateReplacements = $translate;
		return $this;
	}


	public function setColumn(mixed $column): static
	{
		$this->column = $column;
		return $this;
	}


	public function setDefaultSort(string $dir): static
	{
		$this->grid->setDefaultSort([
			$this->getName() => $dir,
		]);
		return $this;
	}


	/**
	 * @param callable|string $callback callback or string for name of template filename
	 */
	public function setCustomRender(callable|string $callback, array $variables = []): static
	{
		$this->customRender = $callback;
		$this->customRenderVariables = $variables;

		return $this;
	}


	public function setCustomRenderExport(callable $callback): static
	{
		$this->customRenderExport = Closure::fromCallable($callback);
		return $this;
	}


	public function setCellCallback(callable $callback): static
	{
		$this->cellCallback = $callback;
		return $this;
	}


	public function getCellPrototype(mixed $row = null): Html
	{
		$td = $this->cellPrototype;

		if ($td === null) { // cache
			$td = $this->cellPrototype = Html::el('td')
				->setClass(['grid-cell-' . $this->getName()]);
		}

		if ($this->cellCallback && $row !== null) {
			$td = clone $td;
			$td = call_user_func_array($this->cellCallback, [$row, $td]);
		}

		return $td;
	}


	public function getHeaderPrototype(): Html
	{
		if ($this->headerPrototype === null) {
			$this->headerPrototype = Html::el('th')
				->setClass(['column', 'grid-header-' . $this->getName()]);
		}

		if ($this->isSortable() && $this->getSort()) {
			$this->headerPrototype->class[] = $this->getSort() === self::ORDER_DESC
				? 'desc'
				: 'asc';
		}

		return $this->headerPrototype;
	}


	/**
	 * @internal
	 */
	public function getColumn(): ?string
	{
		return $this->column ?: $this->getName();
	}


	/**
	 * @internal
	 */
	public function getSort(): ?string
	{
		if ($this->sort === null) {
			$name = $this->getName();

			$sort = $this->grid->sort[$name] ?? null;

			$this->sort = $sort ?? null;
		}

		return $this->sort;
	}


	/**
	 * @internal
	 */
	public function getCustomRender(): mixed
	{
		return $this->customRender;
	}


	/**
	 * @internal
	 */
	public function getCustomRenderVariables(): array
	{
		return $this->customRenderVariables;
	}


	/**
	 * @internal
	 */
	#[Override]
	public function getLabel(): string
	{
		return is_string($this->label)
			? $this->translate($this->label)
			: $this->label;
	}


	/**
	 * @internal
	 */
	public function isSortable(): bool
	{
		return $this->sortable;
	}


	/**
	 * @internal
	 */
	public function hasFilter(): bool
	{
		return (bool) $this->grid->getFilter($this->getName(), false);
	}


	/**
	 * @internal
	 */
	public function render(mixed $row): mixed
	{
		if (is_callable($this->customRender)) {
			return call_user_func_array($this->customRender, [$row, $this->customRenderVariables]);
		}

		$value = $this->getValue($row);
		return $this->formatValue($value);
	}


	/**
	 * @internal
	 */
	public function renderExport(mixed $row): mixed
	{
		if (is_callable($this->customRenderExport)) {
			return call_user_func_array($this->customRenderExport, [$row]);
		}

		$value = $this->getValue($row);
		$replaced = (string) $this->applyReplacement($value);
		// a replacement printed as text is the plain text already, stripping would cut a name like Bob <bob@x.sk>
		return $this->isEscapedReplacement($value) ? $replaced : strip_tags($replaced);
	}


	/**
	 * @throws Exception
	 */
	protected function getValue(mixed $row): mixed
	{
		$column = $this->getColumn();
		if (is_string($column)) {
			return $this->grid->getProperty($row, Helpers::unformatColumnName($column));
		} elseif (is_callable($column)) {
			return call_user_func_array($column, [$row]);
		}
		throw new Exception('Column must be string or callback.');
	}


	/**
	 * The replacement keys sorted by the text they show, so the column sorts by that text, not by its values; null
	 * when the column has no replacement or one is a pattern with %value.
	 * @return list<int|string>|null
	 */
	public function getReplacementOrder(Collator $collator): ?array
	{
		if ($this->replacements === []) {
			return null;
		}

		$texts = [];
		foreach ($this->replacements as $key => $replaced) {
			if (is_scalar($replaced) && $this->translateReplacements) {
				$replaced = $this->translate((string) $replaced);
			}
			$text = (string) $replaced;
			if (str_contains($text, self::VALUE_IDENTIFIER)) {
				return null;
			}
			// the text a reader sees: a replacement printed as text is it already; markup is stripped, an escaped Html
			// name sorts as A<B, not as A&lt;B
			$texts[$key] = isset($this->escapedReplacements[$key]) && is_string($replaced)
				? $text
				: html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}

		$collator->asort($texts);
		return array_keys($texts);
	}


	/**
	 * Whether the value is replaced by a string printed as text.
	 */
	protected function isEscapedReplacement(mixed $value): bool
	{
		$key = self::replacementKey($value);
		return $key !== null && isset($this->escapedReplacements[$key]) && is_string($this->replacements[$key] ?? null);
	}


	/**
	 * @param bool $html the value goes to a cell, so a replacement set to be escaped is escaped
	 */
	protected function applyReplacement(mixed $value, bool $html = false): mixed
	{
		$key = self::replacementKey($value);
		if ($key === null) {
			return $value;
		}

		if (isset($this->replacements[$key])) {
			$replaced = $this->replacements[$key];
			if (is_scalar($replaced) && $this->translateReplacements) {
				$replaced = $this->translate($replaced);
			}
			if ($html && isset($this->escapedReplacements[$key]) && is_string($replaced)) {
				$replaced = HtmlHelpers::escapeText($replaced);
			}

			// a replacement may be Html (an icon) - only a string one takes the value in place of %value
			$value = is_string($value) && is_string($replaced)
				? str_replace(static::VALUE_IDENTIFIER, $value, $replaced)
				: $replaced;
		}

		return $value;
	}


	/**
	 * The key of the value's replacement: a bool is a PHP array key 0 / 1 ([true => 'Yes', false => 'No']), null the key
	 * ''; null when the value cannot be replaced (an object).
	 */
	private static function replacementKey(mixed $value): ?string
	{
		if (!is_scalar($value) && $value !== null) {
			return null;
		}
		return is_bool($value) ? (string) (int) $value : (string) $value;
	}


	protected function formatValue(mixed $value): mixed
	{
		$value = is_string($value)
			? HtmlHelpers::escapeText($value)
			: $value;

		return $this->applyReplacement($value, html: true);
	}


	/* Aliases for filters */

	public function setFilterText(): Text
	{
		return $this->grid->addFilterText($this->getName(), $this->label);
	}


	public function setFilterDate(): Date
	{
		return $this->grid->addFilterDate($this->getName(), $this->label);
	}


	public function setFilterDateRange(): DateRange
	{
		return $this->grid->addFilterDateRange($this->getName(), $this->label);
	}


	public function setFilterCheck(): Check
	{
		return $this->grid->addFilterCheck($this->getName(), $this->label);
	}


	public function setFilterSelect(?array $items = null, bool $multiple = false): Select
	{
		return $this->grid->addFilterSelect($this->getName(), $this->label, $items, $multiple);
	}


	public function setFilterNumber(): Number
	{
		return $this->grid->addFilterNumber($this->getName(), $this->label);
	}


	public function setFilterCustom(Control $formControl): Custom
	{
		return $this->grid->addFilterCustom($this->getName(), $formControl);
	}
}

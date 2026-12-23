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

namespace Grido\DataSources;

/**
 * Sorting of a column by a given order of its values - a column with replacements sorts by the text it shows, not by
 * the key it holds. Values outside the order come after the listed ones (before them when descending), sorted by
 * themselves. Only ArraySource gets it: an SQL source would need ORDER BY FIELD(), which no index can serve.
 */
final class KeyOrder
{
	/**
	 * @param list<int|string> $keys the column's values in the order to sort by
	 */
	public function __construct(
		public readonly array $keys,
		public readonly bool $descending = false,
	) {}


	public function getDirection(): string
	{
		return $this->descending ? 'DESC' : 'ASC';
	}
}

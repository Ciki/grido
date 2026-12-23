<?php

/**
 * Test: Column.
 *
 * @author     Petr Bugyík
 * @package    Grido\Tests
 */

namespace Grido\Tests;

use Grido\Translations\FileTranslator;
use Tester\Assert,
    Grido\Grid,
    Grido\Components\Columns\Column;

require_once __DIR__ . '/../bootstrap.php';

class ColumnTest extends \Tester\TestCase
{
    function testSetSortable()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column')->setSortable();
        Assert::true($column->isSortable());

        $column->setSortable(FALSE);
        Assert::false($column->isSortable());
    }

    function testSetReplacement()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column')->setReplacement(['value' => 'new_value', 'replace' => '%value it!']);
        Assert::same('new_value', $column->render(['column' => 'value']));
        Assert::same('unknown', $column->render(['column' => 'unknown']));
        Assert::same('replace it!', $column->render(['column' => 'replace'])); //Column::VALUE_IDENTIFIER

        $value = new \stdClass;
        Assert::same($value, $column->render(['column' => $value]));

        $column->setReplacement(['value' => 'new_value', '' => 'IS NULL']);
        Assert::same('IS NULL', $column->render(['column' => NULL]));

        $column->setReplacement(['value' => 'new_value', '' => 'IS EMPTY']);
        Assert::same('IS NULL', $column->render(['column' => '']));

        $column->setReplacement([TRUE => 'Yes', FALSE => 'No']);
        Assert::same('No', $column->render(['column' => FALSE]));

        $grid->translator = new FileTranslator('cs', ['female' => 'žena']);
        $column->setReplacement(['f' => 'female']);
        Assert::same('žena', $column->render(['column' => 'f']));
    }

    function testSetReplacementEscaped()
    {
        $grid = Helper::attachedGrid();
        $html = \Nette\Utils\Html::el('b')->setText('icon');
        $names = [5 => '<b>A & B</b>', 6 => $html, 7 => '<i>%value</i> km'];

        // a string replacement is printed as HTML by default
        $raw = $grid->addColumnText('raw', 'Raw')->setReplacement($names, FALSE);
        Assert::same('<b>A & B</b>', $raw->render(['raw' => 5]));

        // escaped it is printed as text, an Html one stays as it is, a %value pattern takes the escaped value
        $escaped = $grid->addColumnText('escaped', 'Escaped')->setReplacement($names, FALSE, TRUE);
        Assert::same('&lt;b&gt;A &amp; B&lt;/b&gt;', $escaped->render(['escaped' => 5]));
        Assert::same($html, $escaped->render(['escaped' => 6]));
        Assert::same('&lt;i&gt;7&lt;/i&gt; km', $escaped->render(['escaped' => '7']));
        // an export takes the text as it is, nothing stripped
        Assert::same('<b>A & B</b>', $escaped->renderExport(['escaped' => 5]));
        $email = $grid->addColumnText('email', 'Email')->setReplacement([1 => 'Bob <bob@x.sk>'], FALSE, TRUE);
        Assert::same('Bob <bob@x.sk>', $email->renderExport(['email' => 1]));

        // a later call without escaping leaves the escaped replacements escaped
        $escaped->setReplacement(['' => '<i>none</i>'], FALSE);
        Assert::same('&lt;b&gt;A &amp; B&lt;/b&gt;', $escaped->render(['escaped' => 5]));
        Assert::same('<i>none</i>', $escaped->render(['escaped' => NULL]));

        // translated first, then escaped
        $grid->translator = new FileTranslator('cs', ['name' => 'R&D']);
        $translated = $grid->addColumnText('translated', 'Translated')->setReplacement(['n' => 'name'], TRUE, TRUE);
        Assert::same('R&amp;D', $translated->render(['translated' => 'n']));

        // a date column escapes too
        $date = $grid->addColumnDate('date', 'Date')->setReplacement(['' => '<none>'], FALSE, TRUE);
        Assert::same('&lt;none&gt;', $date->render(['date' => NULL]));
        Assert::same('<none>', $date->renderExport(['date' => NULL]));
    }

    function testSetColumn()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column');
        Assert::same('column', $column->column);

        $column->setColumn('new_column');
        Assert::same('new_column', $column->column);
    }

    function testSetDefaultSort()
    {
        $grid = Helper::attachedGrid();
        $grid->addColumnText('column', 'Column')->setDefaultSort(Column::ORDER_DESC);
        Assert::same(['column' => Column::ORDER_DESC], $grid->defaultSort);
    }

    function testSetCustomRender()
    {
        $grid = Helper::attachedGrid();
        $testCustomVariables = ['var' => 'TEST'];
        $column = $grid->addColumnText('column', 'Column')->setCustomRender(function($row, $variables) use ($testCustomVariables) {
            Assert::same($testCustomVariables, $variables);
            return 'CUSTOM_RENDER-' . $row['column'];
        }, $testCustomVariables);
        Assert::same('CUSTOM_RENDER-TEST', $column->render(['column' => 'TEST']));

        Helper::grid(function(Grid $grid){
            $grid->setModel([['id' => 1, 'column' => 'TEST']]);
            $grid->addColumnText('column', 'Column')->setCustomRender(__DIR__ . '/files/Column.customRender.latte', ['var' => 'TEST']);
        })->run();

        ob_start();
            Helper::$grid->render();
        $output = ob_get_clean();
        $node = \Tester\DomQuery::fromHtml($output)->find('.grid-cell-column');
        Assert::same('TEST-CUSTOM_TEMPLATE-TEST', trim((string) $node[0]));
    }

    function testSetCustomRenderExport()
    {
        $grid = Helper::attachedGrid();
        $test = ['column' => 'TEST'];
        $column = $grid->addColumnText('column', 'Column')->setCustomRenderExport(function($row) use ($test) {
            Assert::same($row, $test);
            return 'CUSTOM_RENDER_EXPORT-' . $row['column'];
        });
        Assert::same('CUSTOM_RENDER_EXPORT-TEST', $column->renderExport($test));
    }

    function testSetTruncate()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column')->setTruncate(5);
        Assert::same("valu…", $column->render(['column' => 'valuee']));

        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column')->setTruncate(5, '--');
        Assert::same('val--', $column->render(['column' => 'valuee']));
    }

    function testSetCellCallback()
    {
        Helper::grid(function(Grid $grid) {
            $testRow = ['id' => 1, 'column' => 'Value'];
            $grid->setModel([$testRow]);
            $grid->addColumnText('column', 'Column')->setCellCallback(function($row, $td) use ($testRow) {
                Assert::same($testRow, $row);
                $td->class[] = 'test_class';
                return $td;
            });
        })->run();

        ob_start();
            Helper::$grid->render();
        $output = ob_get_clean();
        $node = \Tester\DomQuery::fromHtml($output)->find('.grid-cell-column');
        Assert::same('grid-cell-column test_class', (string) $node[0]->attributes());
    }

    function testGetCellPrototype()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column');
        Assert::type('\Nette\Utils\Html', $column->getCellPrototype());
        Assert::same('td', $column->getCellPrototype()->getName());
    }

    function testGetHeaderPrototype()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column');
        Assert::type('\Nette\Utils\Html', $column->getHeaderPrototype());
        Assert::same('th', $column->getHeaderPrototype()->getName());
    }

    function testGetSort()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column');
        Assert::null($column->sort);

        Helper::grid(function(Grid $grid){
            $grid->setModel([]);
            $grid->addColumnText('column', 'Column')->setDefaultSort(Column::ORDER_ASC);
            $grid->data;
        })->run();

        Assert::same(Column::ORDER_ASC, Helper::$grid->getColumn('column')->sort);
    }

    function testHasFilter()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column');
        Assert::false($column->hasFilter());

        $grid = Helper::attachedGrid();
        $grid->addColumnText('column', 'Column')->setFilterText();
        Assert::true($grid->getColumn('column')->hasFilter());
    }

    function testRender()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column');
        Assert::same('test', $column->render(['column' => 'test']));
        Assert::same('&lt;script&gt;alert("XSS")&lt;/script&gt;', $column->render(['column' => '<script>alert("XSS")</script>']));
    }

    function testRenderExport()
    {
        $grid = Helper::attachedGrid();
        $column = $grid->addColumnText('column', 'Column')->setReplacement([
            'value' => 'new_value', 'html' => \Nette\Utils\Html::el('b')->setText('html')
        ]);
        Assert::same('new_value', $column->renderExport(['column' => 'value']));
        Assert::same('test', $column->renderExport(['column' => 'test']));
        Assert::same('html', $column->renderExport(['column' => 'html']));
    }

    /**********************************************************************************************/

    function testHasColumns()
    {
        $grid = Helper::attachedGrid();
        Assert::false($grid->hasColumns());

        $grid->addColumnText('column', 'Column');
        Assert::false($grid->hasColumns());
        Assert::true($grid->hasColumns(FALSE));
    }

    function testAddColumn() //addColumn*()
    {
        $grid = Helper::attachedGrid();
        $label = 'Column';

        $name = 'text';
        $grid->addColumnText($name, $label);
        $component = $grid->getColumn($name);
        Assert::type('\Grido\Components\Columns\Text', $component);
        Assert::type('\Grido\Components\Columns\Column', $component);
        Assert::same($label, $component->label);

        $name = 'foo.bar';
        $grid->addColumnText($name, $label);
        $component = $grid->getColumn($name);
        Assert::type('\Grido\Components\Columns\Text', $component);
        Assert::type('\Grido\Components\Columns\Column', $component);
        Assert::same($label, $component->label);

        $name = 'email';
        $grid->addColumnEmail($name, $label);
        $component = $grid->getColumn($name);
        Assert::type('\Grido\Components\Columns\Email', $component);
        Assert::type('\Grido\Components\Columns\Text', $component);
        Assert::same($label, $component->label);

        $name = 'link';
        $grid->addColumnLink($name, $label);
        $component = $grid->getColumn($name);
        Assert::type('\Grido\Components\Columns\Link', $component);
        Assert::type('\Grido\Components\Columns\Text', $component);
        Assert::same($label, $component->label);

        $name = 'date';
        $format = \Grido\Components\Columns\Date::FORMAT_DATE;
        $grid->addColumnDate($name, $label, $format);
        $component = $grid->getColumn($name);
        Assert::type('\Grido\Components\Columns\Date', $component);
        Assert::type('\Grido\Components\Columns\Column', $component);
        Assert::same($label, $component->label);
        Assert::same($format, $component->dateFormat);

        $name = 'number';
        $decimals = 1;
        $decPoint = ',';
        $thousandsSep = '.';
        $grid->addColumnNumber($name, $label, $decimals, $decPoint, $thousandsSep);
        $component = $grid->getColumn($name);
        Assert::type('\Grido\Components\Columns\Number', $component);
        Assert::type('\Grido\Components\Columns\Column', $component);
        Assert::same($label, $component->label);
        Assert::same([
            \Grido\Components\Columns\Number::NUMBER_FORMAT_DECIMALS => $decimals,
            \Grido\Components\Columns\Number::NUMBER_FORMAT_DECIMAL_POINT => $decPoint,
            \Grido\Components\Columns\Number::NUMBER_FORMAT_THOUSANDS_SEPARATOR => $thousandsSep,
            \Grido\Components\Columns\Number::NUMBER_FORMAT_DECIMALS_MAX => 2,
        ], $component->numberFormat);

        // getter
        Assert::exception(function() use ($grid) {
            $grid->getColumn('column');
        }, 'Nette\InvalidArgumentException');
        Assert::same(NULL, $grid->getColumn('column', FALSE));

        $grid = Helper::attachedGrid();
        Assert::null($grid->getColumn('column'));
    }

    function testSetFilter() //setFilter*()
    {
        $name = 'column';
        $label = 'Column';

        $grid = Helper::attachedGrid();
        $fiter = $grid->addColumnText($name, $label)->setFilterText();
        Assert::type('\Grido\Components\Filters\Text', $fiter);
        Assert::same('Grido\Components\Filters\Text', $fiter->type);
        Assert::same($name, $fiter->getName());
        Assert::same($label, $fiter->label);

        $grid = Helper::attachedGrid();
        $fiter = $grid->addColumnText($name, $label)->setFilterDate();
        Assert::type('\Grido\Components\Filters\Date', $fiter);
        Assert::same($name, $fiter->getName());
        Assert::same($label, $fiter->label);

        $grid = Helper::attachedGrid();
        $fiter = $grid->addColumnText($name, $label)->setFilterDateRange();
        Assert::type('\Grido\Components\Filters\DateRange', $fiter);
        Assert::same($name, $fiter->getName());
        Assert::same($label, $fiter->label);

        $grid = Helper::attachedGrid();
        $fiter = $grid->addColumnText($name, $label)->setFilterCheck();
        Assert::type('\Grido\Components\Filters\Check', $fiter);
        Assert::same($name, $fiter->getName());
        Assert::same($label, $fiter->label);

        $grid = Helper::attachedGrid();
        $items = ['one' => 'One'];
        $fiter = $grid->addColumnText($name, $label)->setFilterSelect($items);
        Assert::type('\Grido\Components\Filters\Select', $fiter);
        Assert::same($name, $fiter->getName());
        Assert::same($label, $fiter->label);
        Assert::same($items, $fiter->control->items);

        $grid = Helper::attachedGrid();
        $fiter = $grid->addColumnText($name, $label)->setFilterNumber();
        Assert::type('\Grido\Components\Filters\Number', $fiter);
        Assert::same($name, $fiter->getName());
        Assert::same($label, $fiter->label);

        $grid = Helper::attachedGrid();
        $fiter = $grid->addColumnText($name, $label)->setFilterCustom(new \Nette\Forms\Controls\TextArea);
        Assert::type('\Grido\Components\Filters\Custom', $fiter);
        Assert::same($name, $fiter->getName());
    }
}

run(__FILE__);

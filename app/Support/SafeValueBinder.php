<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Spreadsheet cells that start with "=" are formulas. A company or customer name typed as
 * `=HYPERLINK(...)` would run when someone opens an export, so text starting with "=" is
 * always stored as plain text. The one formula our own exports write (a column SUM) is allowed.
 */
class SafeValueBinder extends DefaultValueBinder
{
    private const OWN_FORMULA = '/^=SUM\([A-Z]{1,3}\d+:[A-Z]{1,3}\d+\)$/';

    public function bindValue(Cell $cell, mixed $value = null): bool
    {
        if (is_string($value) && str_starts_with($value, '=') && preg_match(self::OWN_FORMULA, $value) !== 1) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}

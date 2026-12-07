<?php

use App\Support\CsvCell;

it('prefixes values that a spreadsheet would evaluate', function (string $value) {
    expect(CsvCell::safe($value))->toBe("'".$value);
})->with(['=1+1', '+98912', '-2+3', '@SUM(A1)', "\t=cmd", "\r=cmd", '  =x', '＝1+1']);

it('leaves ordinary text and numbers untouched', function (mixed $value) {
    expect(CsvCell::safe($value))->toBe($value);
})->with(['علی رضایی', '09121234567', 'a=b', '', 250000, 12.5, null]);

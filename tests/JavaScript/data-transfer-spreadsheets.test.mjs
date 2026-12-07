import assert from 'node:assert/strict';
import test from 'node:test';
import * as XLSX from 'xlsx';
import { convertSpreadsheetToCsv } from '../../resources/js/data-transfer-spreadsheets.js';

test('converts XLS, XLSX, and XLSB files to UTF-8 CSV without changing cell text', async () => {
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, XLSX.utils.aoa_to_sheet([
        ['item_code', 'title'],
        ['', 'Résumé – sample'],
    ]), 'Items');

    for (const extension of ['xls', 'xlsx', 'xlsb']) {
        const bytes = XLSX.write(workbook, { type: 'array', bookType: extension });
        const source = new File([bytes], `synthetic.${extension}`);
        const csv = await convertSpreadsheetToCsv(source);

        assert.ok((await csv.text()).includes('Résumé – sample'), `${extension} text should survive conversion`);
        const csvBytes = await csv.arrayBuffer();
        assert.doesNotThrow(() => new TextDecoder('utf-8', { fatal: true }).decode(csvBytes));
    }
});

test('rejects spreadsheet formulas before generating import CSV', async () => {
    const workbook = XLSX.utils.book_new();
    const worksheet = XLSX.utils.aoa_to_sheet([['title'], ['unsafe']]);
    worksheet.B2 = { t: 'n', f: '1+1', v: 2 };
    worksheet['!ref'] = 'A1:B2';
    XLSX.utils.book_append_sheet(workbook, worksheet, 'Items');
    const bytes = XLSX.write(workbook, { type: 'array', bookType: 'xlsx' });
    const source = new File([bytes], 'formula.xlsx');

    await assert.rejects(() => convertSpreadsheetToCsv(source), /Formula cells are not accepted/);
});

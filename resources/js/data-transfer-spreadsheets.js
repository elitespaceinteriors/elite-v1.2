import * as XLSX from 'xlsx';

const MAX_FILE_BYTES = 10 * 1024 * 1024;
const MAX_PHYSICAL_ROWS = 5021;
const MAX_COLUMNS = 80;

export async function convertSpreadsheetToCsv(file) {
    const workbook = XLSX.read(await file.arrayBuffer(), {
        type: 'array',
        cellFormula: true,
        cellDates: false,
        dense: false,
        WTF: true,
    });

    const firstSheetName = workbook.SheetNames[0];
    const worksheet = firstSheetName ? workbook.Sheets[firstSheetName] : null;
    if (!worksheet?.['!ref']) throw new Error('The first worksheet is empty.');

    const range = XLSX.utils.decode_range(worksheet['!ref']);
    if (range.e.r + 1 > MAX_PHYSICAL_ROWS) {
        throw new Error('The first worksheet exceeds the 5,000-row import limit. Remove extra rows and try again.');
    }
    if (range.e.c + 1 > MAX_COLUMNS) {
        throw new Error('The first worksheet exceeds the 80-column import limit. Remove extra columns and try again.');
    }

    for (let row = range.s.r; row <= range.e.r; row += 1) {
        for (let column = range.s.c; column <= range.e.c; column += 1) {
            const cell = worksheet[XLSX.utils.encode_cell({ r: row, c: column })];
            if (cell?.f) {
                throw new Error(`Formula cells are not accepted (row ${row + 1}). Replace formulas with their values before importing.`);
            }
        }
    }

    const csv = XLSX.utils.sheet_to_csv(worksheet, { blankrows: true, forceQuotes: true });
    const converted = new File([new TextEncoder().encode(csv)], file.name.replace(/\.[^.]+$/, '') + '.csv', {
        type: 'text/csv;charset=utf-8',
    });
    if (converted.size > MAX_FILE_BYTES) throw new Error('The converted CSV exceeds the 10 MB upload limit.');
    return converted;
}

if (typeof window !== 'undefined') {
    window.dataTransferUpload = ($wire) => ({
        dragging: false,
        loading: false,
        progress: 0,
        error: '',

        async handleFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            this.error = '';
            this.progress = 0;
            if (file.size > MAX_FILE_BYTES) {
                this.error = 'The selected file exceeds the 10 MB limit.';
                event.target.value = '';
                return;
            }

            const extension = file.name.split('.').pop()?.toLowerCase();
            if (!['csv', 'xls', 'xlsx', 'xlsb'].includes(extension)) {
                this.error = 'Choose a CSV, XLS, XLSX, or XLSB file.';
                event.target.value = '';
                return;
            }

            this.loading = true;
            try {
                const uploadFile = extension === 'csv' ? file : await convertSpreadsheetToCsv(file);
                await $wire.set('sourceFileName', file.name);
                await $wire.set('sourceFileSize', file.size);
                $wire.upload('upload', uploadFile, () => {
                    this.loading = false;
                    this.progress = 100;
                }, () => {
                    this.loading = false;
                    this.error = 'The file upload failed. Please try again.';
                }, (progressEvent) => {
                    this.progress = progressEvent.detail.progress;
                });
            } catch (error) {
                this.loading = false;
                this.error = error instanceof Error ? error.message : 'The spreadsheet could not be read.';
                event.target.value = '';
            }
        },
    });
}

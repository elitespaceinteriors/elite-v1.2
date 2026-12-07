<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CsvTransferService
{
    private const MAX_ROWS = 5000;

    /** @param list<string> $headers @param iterable<list<string|int|float|null>> $rows */
    public function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ',', '"', '\\');
            foreach ($rows as $row) {
                fputcsv($stream, $this->safeRow($row), ',', '"', '\\');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param list<string> $headers @param iterable<list<string|int|float|null>> $rows */
    public function writeFile(string $path, array $headers, iterable $rows): int
    {
        $stream = fopen($path, 'wb');
        if ($stream === false) throw new \RuntimeException('The private CSV export could not be created.');
        $count = 0;
        try {
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ',', '"', '\\');
            foreach ($rows as $row) {
                fputcsv($stream, $this->safeRow($row), ',', '"', '\\');
                $count++;
            }
        } finally {
            fclose($stream);
        }
        return $count;
    }

    /** @param list<string|int|float|null> $row @return list<string|int|float|null> */
    private function safeRow(array $row): array
    {
        return array_map(static function (string|int|float|null $value): string|int|float|null {
            if (is_string($value) && ! is_numeric($value) && preg_match('/^[\x00-\x20]*[=+@-]/u', $value) === 1) return "'".$value;
            return $value;
        }, $row);
    }

    /** @param list<string> $expectedHeaders @param callable(array<string,string|null>):bool|string $saveRow @param list<string> $optionalHeaders @return array{imported:int,added:int,updated:int,failed:int,skipped:int,errors:list<array{row:int,message:string}>} */
    public function import(UploadedFile $file, array $expectedHeaders, callable $saveRow, array $optionalHeaders = []): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded CSV could not be read.']);
        }

        try {
            $headers = fgetcsv($stream, 0, ',', '"', '\\');
            if (! is_array($headers) || $headers === []) {
                throw ValidationException::withMessages(['file' => 'The CSV is empty or has no header row.']);
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            $headers = array_map(static fn ($header): string => trim((string) $header), $headers);
            $sortedActual = $headers;
            $sortedExpected = $expectedHeaders;
            sort($sortedActual);
            sort($sortedExpected);
            $allowedHeaderSets = [$sortedExpected];
            if ($optionalHeaders !== []) {
                $withoutOptional = array_values(array_diff($sortedExpected, $optionalHeaders));
                sort($withoutOptional);
                $allowedHeaderSets[] = $withoutOptional;
            }
            if (count(array_unique($headers)) !== count($headers) || ! in_array($sortedActual, $allowedHeaderSets, true)) {
                throw ValidationException::withMessages(['file' => 'CSV headers must match the downloaded sample template: '.implode(', ', $expectedHeaders).'.']);
            }

            $summary = ['imported' => 0, 'added' => 0, 'updated' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []];
            $recordNumber = 1;
            while (($cells = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
                $recordNumber++;
                if ($recordNumber > self::MAX_ROWS + 1) {
                    throw ValidationException::withMessages(['file' => 'A CSV import can contain at most '.self::MAX_ROWS.' data rows.']);
                }
                if ($cells === [null] || array_filter($cells, static fn ($cell): bool => trim((string) $cell) !== '') === []) {
                    $summary['skipped']++;
                    continue;
                }
                if (count($cells) !== count($headers)) {
                    $summary['failed']++;
                    $this->addError($summary, $recordNumber, 'This row has '.count($cells).' columns; expected '.count($headers).'.');
                    continue;
                }
                $row = array_combine($headers, array_map(static fn ($cell): ?string => trim((string) $cell) === '' ? null : trim((string) $cell), $cells));
                try {
                    $result = $saveRow($row);
                    if ($result === 'updated') {
                        $summary['updated']++;
                        $summary['imported']++;
                    } elseif ($result) {
                        $summary['imported']++;
                        $summary['added']++;
                    } else {
                        $summary['skipped']++;
                    }
                } catch (ValidationException $exception) {
                    $summary['failed']++;
                    $this->addError($summary, $recordNumber, collect($exception->errors())->flatten()->first() ?? 'The row is invalid.');
                } catch (QueryException $exception) {
                    if ((string) $exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $summary['skipped']++;
                }
            }

            return $summary;
        } finally {
            fclose($stream);
        }
    }

    /** @param array<string,mixed> $row @param array<string,string|array<int,string>> $rules @return array<string,mixed> */
    public function validateRow(array $row, array $rules): array
    {
        $validator = Validator::make($row, $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['row' => $validator->errors()->all()]);
        }
        return $validator->validated();
    }

    /** @param array{errors:list<array{row:int,message:string}>} $summary */
    private function addError(array &$summary, int $row, string $message): void
    {
        if (count($summary['errors']) < 100) {
            $summary['errors'][] = ['row' => $row, 'message' => $message];
        }
    }
}

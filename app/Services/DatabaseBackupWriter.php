<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Writes a portable logical SQL dump using the configured connection. */
final class DatabaseBackupWriter
{
    public function write(string $path): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Database backups currently support MySQL/MariaDB and SQLite connections.');
        }

        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Unable to create the database dump file.');
        }
        try {
            fwrite($handle, "-- Elite MBOQ logical database backup\n-- Driver: {$driver}\n-- Generated: ".now()->toIso8601String()."\n\n");
            if ($driver === 'mysql') fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\nSTART TRANSACTION;\n\n");
            else fwrite($handle, "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");
            foreach ($this->tables($driver) as $table) {
                $this->writeTable($handle, $driver, $table);
            }
            if ($driver === 'mysql') fwrite($handle, "COMMIT;\nSET FOREIGN_KEY_CHECKS=1;\n");
            else fwrite($handle, "COMMIT;\nPRAGMA foreign_keys=ON;\n");
        } finally {
            fclose($handle);
        }
    }

    /** @return list<string> */
    private function tables(string $driver): array
    {
        if ($driver === 'mysql') {
            return array_values(array_map(static fn (object $row): string => (string) array_values((array) $row)[0], DB::select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE'])));
        }

        return array_values(array_map(static fn (object $row): string => (string) $row->name,
            DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")));
    }

    /** @param resource $handle */
    private function writeTable($handle, string $driver, string $table): void
    {
        $quoted = $this->identifier($table, $driver);
        if ($driver === 'mysql') {
            $create = DB::select('SHOW CREATE TABLE '.$quoted)[0] ?? null;
            $ddl = $create ? (string) (array_values((array) $create)[1] ?? '') : '';
        } else {
            $row = DB::select("SELECT sql FROM sqlite_master WHERE type='table' AND name=?", [$table])[0] ?? null;
            $ddl = (string) ($row->sql ?? '');
        }
        if ($ddl !== '') fwrite($handle, "DROP TABLE IF EXISTS {$quoted};\n{$ddl};\n");
        $columns = DB::connection()->getSchemaBuilder()->getColumnListing($table);
        if ($columns === []) return;
        $columnSql = implode(', ', array_map(fn (string $column): string => $this->identifier($column, $driver), $columns));
        foreach (DB::table($table)->orderBy($columns[0])->cursor() as $row) {
            $values = [];
            foreach ($columns as $column) $values[] = $this->literal($row->{$column}, $driver);
            fwrite($handle, "INSERT INTO {$quoted} ({$columnSql}) VALUES (".implode(', ', $values).");\n");
        }
        fwrite($handle, "\n");
    }

    private function identifier(string $identifier, string $driver): string
    {
        $quote = $driver === 'mysql' ? '`' : '"';
        return $quote.str_replace($quote, $quote.$quote, $identifier).$quote;
    }

    private function literal(mixed $value, string $driver): string
    {
        if ($value === null) return 'NULL';
        if (is_bool($value) || is_int($value) || is_float($value)) return (string) (int) $value;
        $text = (string) $value;
        if (preg_match('//u', $text) !== 1) return ($driver === 'mysql' ? '0x' : "X'").bin2hex($text).($driver === 'mysql' ? '' : "'");
        return DB::connection()->getPdo()->quote($text);
    }
}

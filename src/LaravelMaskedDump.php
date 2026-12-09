<?php

namespace BeyondCode\LaravelMaskedDumper;

use Illuminate\Console\OutputStyle;
use BeyondCode\LaravelMaskedDumper\TableDefinitions\TableDefinition;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Illuminate\Database\Connection as DatabaseConnection;
use Illuminate\Database\Query\Builder;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

class LaravelMaskedDump
{
    /** @var DumpSchema */
    protected $definition;

    /** @var OutputStyle */
    protected $output;

    /** @var AbstractPlatform */
    protected $platform;

    /** @var string */
    protected $escapeString = "`";

    public function __construct(DumpSchema $definition, OutputStyle $output)
    {
        $this->definition = $definition;
        $this->output = $output;
        $this->platform = $this->getPlatform($this->definition->getConnection());

        if($this->platform instanceof PostgreSQLPlatform) {
            $this->escapeString = '"';
        }
    }

    public function dump()
    {
        $stream = fopen('php://temp', 'w+');
        $this->dumpToStream($stream);
        rewind($stream);
        $dump = stream_get_contents($stream);
        fclose($stream);

        return $dump;
    }

    /**
     * @param resource $stream
     */
    public function dumpToStream($stream)
    {
        $tables = $this->definition->getDumpTables();

        $overallTableProgress = $this->output->createProgressBar(count($tables));

        foreach ($tables as $tableName => $table) {
            if ($table->shouldDumpData()) {
                $this->dumpTableData($table, $stream);
            }

            $overallTableProgress->advance();
        }
    }

    protected function transformResultForInsert($row, TableDefinition $table)
    {
        $insertRow = [];

        foreach ($row as $column => $value) {
            // pdo_pgsql returns bytea columns as streams, the only driver to do so.
            $isBytea = is_resource($value);
            if ($isBytea) {
                $value = stream_get_contents($value);
            }

            if ($columnDefinition = $table->findColumn($column)) {
                $value = $columnDefinition->modifyValue($value);
            }

            $insertRow[$column] = $isBytea && is_string($value)
                ? $this->byteaLiteral($value)
                : $this->literal($value);
        }

        return $insertRow;
    }

    protected function literal($value)
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            // Quoted, so that PostgreSQL also accepts it in an integer column, where TRUE and FALSE fail.
            return $value ? "'1'" : "'0'";
        }

        return $this->platform->quoteStringLiteral($value);
    }

    /**
     * Bytes such as a null byte or invalid UTF-8 cannot be written in a string literal. Unlike '\x...',
     * decode() does not depend on the standard_conforming_strings setting.
     */
    protected function byteaLiteral(string $bytes)
    {
        return "decode('" . bin2hex($bytes) . "', 'hex')";
    }

    protected function getPlatform(DatabaseConnection $connection)
    {
        switch ($connection->getDriverName()) {
            case 'mysql':
                return new MySQLPlatform;
            case 'pgsql':
                return new PostgreSQLPlatform;
            case 'sqlite':
                return new SqlitePlatform;
            case 'mariadb':
                return new MariaDBPlatform;
            default:
                throw new \RuntimeException("Unsupported platform: {$connection->getDriverName()}. Please check the documentation for more information.");
        }
    }

    /**
     * @return \Illuminate\Support\LazyCollection
     */
    protected function fetchRows(TableDefinition $table, Builder $queryBuilder)
    {
        if ($this->canPaginateByKey($table, $queryBuilder)) {
            return $queryBuilder->lazyById($table->getQueryChunkSize(), $table->getQueryChunkColumn());
        }

        return $queryBuilder->cursor();
    }

    /**
     * lazyById() orders by the key column, sets its own limit per chunk and appends a condition on the key:
     * a limit, an offset, an order, a selection of columns or a top level orWhere() set with query() would be
     * overridden, would break the pagination, or would make it repeat rows (before Laravel 13 for limit and offset).
     */
    protected function canPaginateByKey(TableDefinition $table, Builder $queryBuilder): bool
    {
        return $table->getQueryChunkSize() > 0
            && $queryBuilder->limit === null
            && $queryBuilder->offset === null
            && empty($queryBuilder->orders)
            && $queryBuilder->columns === null
            && ! $this->hasTopLevelOrWhere($queryBuilder);
    }

    protected function hasTopLevelOrWhere(Builder $queryBuilder): bool
    {
        foreach ($queryBuilder->wheres as $where) {
            if (($where['boolean'] ?? 'and') === 'or') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param resource $stream
     */
    protected function dumpTableData(TableDefinition $table, $stream)
    {
        $queryBuilder = $this->definition->getConnection()->table($table->getDoctrineTable()->getName());

        $table->modifyQuery($queryBuilder);

        $tableName = $table->getDoctrineTable()->getName();
        $tableName = "$this->escapeString$tableName$this->escapeString";

        if ($table->getChunkSize() > 0) {

            $tableName = $table->getDoctrineTable()->getName();

            $this->fetchRows($table, $queryBuilder)
                ->chunk($table->getChunkSize())
                ->each(function ($chunk) use ($table, $tableName, $stream) {
                    $columns = array_keys((array)$chunk->first());
                    $column_names = "($this->escapeString" . join("$this->escapeString, $this->escapeString", $columns) . "$this->escapeString)";

                    $values = $chunk->map(function ($row) use ($table) {
                        $row = $this->transformResultForInsert((array)$row, $table);
                        $query = '(' . join(', ', $row) . ')';
                        return $query;
                    })->join(', ');

                    $this->write($stream, "INSERT INTO $tableName $column_names VALUES " . $values . ';' . PHP_EOL);
                });
        } else {
            $this->fetchRows($table, $queryBuilder)
                ->each(function ($row, $index) use ($table, $tableName, $stream) {
                    $row = $this->transformResultForInsert((array)$row, $table);

                    $query = "INSERT INTO $tableName ($this->escapeString" . implode("$this->escapeString, $this->escapeString", array_keys($row)) . "$this->escapeString) VALUES ";

                    $query .= "(";

                    $firstColumn = true;
                    foreach ($row as $value) {
                        if (!$firstColumn) {
                            $query .= ", ";
                        }
                        $query .= $value;
                        $firstColumn = false;
                    }

                    $query .= ");" . PHP_EOL;

                    $this->write($stream, $query);
                });
        }
    }

    /**
     * @param resource $stream
     */
    protected function write($stream, string $sql)
    {
        if (fwrite($stream, $sql) !== strlen($sql)) {
            throw new \RuntimeException('Could not write the database dump to the output stream. Is the disk full?');
        }
    }
}

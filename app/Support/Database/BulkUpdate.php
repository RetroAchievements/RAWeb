<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Fluent builder for parameterized CASE-based bulk UPDATE statements.
 *
 * Encapsulates CASE SQL generation and positional binding order for
 * single-query batch updates on both MariaDB and SQLite.
 */
final class BulkUpdate
{
    /** @var list<int> */
    private array $ids = [];

    /** @var list<string> */
    private array $setClauses = [];

    /** @var list<int|string> */
    private array $setBindings = [];

    /** @var list<string> */
    private array $whereClauses = [];

    /** @var list<int|string> */
    private array $whereBindings = [];

    private ?string $touchTimestamp = null;

    private function __construct(
        private readonly string $table,
    ) {
    }

    public static function table(string $table): self
    {
        return new self($table);
    }

    /**
     * @param list<int> $ids
     */
    public function whereIds(array $ids): self
    {
        $this->ids = array_values($ids);

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->whereClauses[] = "{$column} IS NULL";

        return $this;
    }

    /**
     * Restrict updates to rows where $column is null or older than the per-ID timestamp.
     *
     * @param array<int, string> $timestampsById
     */
    public function whereTimestampOlderThanById(string $column, array $timestampsById): self
    {
        if (!empty($timestampsById)) {
            [$caseSql, $bindings] = $this->compileIdCase($timestampsById, $column);
            $this->whereClauses[] = "({$column} IS NULL OR {$column} < {$caseSql})";
            array_push($this->whereBindings, ...$bindings);
        }

        return $this;
    }

    /**
     * Set $column to a distinct bound value per row ID.
     *
     * @param array<int, int|string> $valuesById
     */
    public function setById(string $column, array $valuesById): self
    {
        if (!empty($valuesById)) {
            [$caseSql, $bindings] = $this->compileIdCase($valuesById, $column);
            $this->setClauses[] = "{$column} = {$caseSql}";
            array_push($this->setBindings, ...$bindings);
        }

        return $this;
    }

    /**
     * Add a distinct integer delta to $column per row ID, ignoring zero deltas.
     *
     * @param array<int, int> $deltasById
     */
    public function incrementById(string $column, array $deltasById): self
    {
        $nonZeroDeltas = array_filter($deltasById, fn (int $delta): bool => $delta !== 0);
        if (!empty($nonZeroDeltas)) {
            [$caseSql, $bindings] = $this->compileIdCase($nonZeroDeltas, '0');
            $this->setClauses[] = "{$column} = COALESCE({$column}, 0) + {$caseSql}";
            array_push($this->setBindings, ...$bindings);
        }

        return $this;
    }

    /**
     * Advance a timestamp column forward per row ID without overwriting newer DB values.
     *
     * @param array<int, string> $timestampsById
     */
    public function advanceTimestampById(string $column, array $timestampsById): self
    {
        if (empty($timestampsById)) {
            return $this;
        }

        $branches = [];
        foreach ($timestampsById as $id => $timestamp) {
            $branches[] = "WHEN ? THEN CASE WHEN {$column} IS NULL OR {$column} < ? THEN ? ELSE {$column} END";
            array_push($this->setBindings, $id, $timestamp, $timestamp);
        }

        $this->setClauses[] = "{$column} = CASE id " . implode(' ', $branches) . " ELSE {$column} END";

        return $this;
    }

    public function touch(string $timestamp): self
    {
        $this->touchTimestamp = $timestamp;

        return $this;
    }

    public function execute(): int
    {
        if (empty($this->ids) || empty($this->setClauses)) {
            return 0;
        }

        $setClauses = $this->setClauses;
        $bindings = $this->setBindings;

        if ($this->touchTimestamp !== null) {
            $setClauses[] = 'updated_at = ?';
            $bindings[] = $this->touchTimestamp;
        }

        $placeholders = implode(',', array_fill(0, count($this->ids), '?'));
        $whereClauses = [...$this->whereClauses, "id IN ({$placeholders})"];

        array_push($bindings, ...$this->whereBindings, ...$this->ids);

        return DB::update(
            "UPDATE {$this->table} SET " . implode(', ', $setClauses) . ' WHERE ' . implode(' AND ', $whereClauses),
            $bindings,
        );
    }

    /**
     * @param array<int, int|string> $valuesById
     * @return array{0: string, 1: list<int|string>}
     */
    private function compileIdCase(array $valuesById, string $elseExpression): array
    {
        $branches = [];
        $bindings = [];

        foreach ($valuesById as $id => $value) {
            $branches[] = 'WHEN ? THEN ?';
            array_push($bindings, $id, $value);
        }

        return [
            'CASE id ' . implode(' ', $branches) . " ELSE {$elseExpression} END",
            $bindings,
        ];
    }
}

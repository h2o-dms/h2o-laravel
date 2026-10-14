<?php

namespace App\ListViews;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/** SQL expressions are built from application-owned columns; values remain bound. */
final readonly class SortValue
{
    public function __construct(public string $sql, public array $bindings = []) {}

    public static function column(Builder $query, string $column): self
    {
        return new self($query->getQuery()->getGrammar()->wrap($query->getModel()->qualifyColumn($column)));
    }

    public static function relation(Builder $query, string $path, string $column): self
    {
        [$name, $rest] = array_pad(explode('.', $path, 2), 2, null);
        $relation = Relation::noConstraints(fn () => $query->getModel()->{$name}());
        $inner = $relation->getRelated()->newQuery();
        if ($relation instanceof BelongsTo) {
            $inner->whereColumn($relation->getQualifiedOwnerKeyName(), $relation->getQualifiedForeignKeyName());
        } else {
            $inner->whereColumn($relation->getQualifiedForeignKeyName(), $relation->getQualifiedParentKeyName());
        }
        $value = $rest ? self::relation($inner, $rest, $column) : self::column($inner, $column);
        $inner->selectRaw($value->sql, $value->bindings)->limit(1);

        return new self('('.$inner->toSql().')', $inner->getBindings());
    }

    public static function coalesce(self ...$values): self
    {
        return new self('COALESCE('.implode(', ', array_map(fn ($v) => $v->sql, $values)).')', array_merge(...array_map(fn ($v) => $v->bindings, $values)));
    }

    public function nonempty(): self
    {
        return new self("NULLIF(TRIM({$this->sql}), '')", $this->bindings);
    }

    public function text(): self
    {
        return new self("CAST({$this->sql} AS CHAR)", $this->bindings);
    }

    public static function join(Builder $query, self ...$values): self
    {
        $parts = array_map(fn ($value) => "COALESCE({$value->sql}, '')", $values);
        $sql = $query->getConnection()->getDriverName() === 'mysql'
            ? 'TRIM(CONCAT('.implode(", ' ', ", $parts).'))'
            : 'TRIM('.implode(" || ' ' || ", $parts).')';

        return new self($sql, array_merge(...array_map(fn ($value) => $value->bindings, $values)));
    }

    public function number(): self
    {
        return new self("CAST({$this->sql} AS DECIMAL(24, 6))", $this->bindings);
    }

    public static function days(Builder $query, self $from, self $to): self
    {
        $sql = $query->getConnection()->getDriverName() === 'mysql'
            ? "TIMESTAMPDIFF(DAY, DATE({$from->sql}), DATE({$to->sql}))"
            : "CAST(julianday(date({$to->sql})) - julianday(date({$from->sql})) AS INTEGER)";
        $bindings = $query->getConnection()->getDriverName() === 'mysql'
            ? [...$from->bindings, ...$to->bindings] : [...$to->bindings, ...$from->bindings];

        return new self($sql, $bindings);
    }

    public function json(Builder $query, string $key): self
    {
        $path = '$.'.json_encode($key, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $extract = "JSON_EXTRACT({$this->sql}, ?)";
        if ($query->getConnection()->getDriverName() === 'mysql') {
            $extract = "NULLIF(JSON_UNQUOTE({$extract}), 'null')";
        }

        return new self("CASE WHEN JSON_VALID({$this->sql}) THEN {$extract} ELSE NULL END", [...$this->bindings, ...$this->bindings, $path]);
    }
}

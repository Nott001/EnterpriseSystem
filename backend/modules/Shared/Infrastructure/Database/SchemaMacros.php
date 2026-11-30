<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;

/**
 * Column helpers for the 01b §3 type aliases, so every migration spells types the same way.
 * CHECK constraints are added after Schema::create() with SchemaMacros::check().
 */
final class SchemaMacros
{
    public static function register(): void
    {
        Blueprint::macro('ulidPublic', function (): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->char('ulid', 26)->charset('ascii')->collation('ascii_bin')
                ->unique('uq_'.$this->getTable().'_ulid');
        });

        Blueprint::macro('xref', function (string $column, bool $nullable = false): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->char($column, 26)->charset('ascii')->collation('ascii_bin')->nullable($nullable);
        });

        Blueprint::macro('code', function (string $column, int $length): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->string($column, $length)->charset('ascii')->collation('ascii_bin');
        });

        Blueprint::macro('str', function (string $column, int $length): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->string($column, $length);
        });

        Blueprint::macro('money', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->bigInteger($column)->default(0);
        });

        Blueprint::macro('rate', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->unsignedInteger($column);
        });

        Blueprint::macro('hours', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->unsignedInteger($column)->default(0);
        });

        Blueprint::macro('ts', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->dateTime($column, 6);
        });

        Blueprint::macro('boolFlag', function (string $column, bool $default = false): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->boolean($column)->default($default);
        });

        Blueprint::macro('hash64', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->char($column, 64)->charset('ascii')->collation('ascii_bin');
        });

        Blueprint::macro('ip', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->string($column, 45)->charset('ascii')->collation('ascii_bin');
        });

        Blueprint::macro('userAgent', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->string($column, 255);
        });

        // ENC: Laravel encrypter payload (01b §3). Never indexed, never in WHERE.
        Blueprint::macro('enc', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->text($column);
        });

        // BIDX: hex HMAC-SHA256 blind index of the normalised value (01b §3, CRY-03).
        Blueprint::macro('bidx', function (string $column): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->char($column, 64)->charset('ascii')->collation('ascii_bin');
        });

        // VER: optimistic lock; the ETag is "ulid:version" (01b §3, 02 §5).
        Blueprint::macro('ver', function (): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->unsignedInteger('version')->default(1);
        });

        Blueprint::macro('stamps', function (): void {
            /** @var Blueprint $this */
            $this->dateTime('created_at', 6);
            $this->dateTime('updated_at', 6);
        });
    }

    /** Adds `chk_<table>_<name>` (MySQL 8.0.16+ enforces CHECK constraints). */
    public static function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE `%s` ADD CONSTRAINT `chk_%s_%s` CHECK (%s)', $table, $table, $name, $expression));
    }
}

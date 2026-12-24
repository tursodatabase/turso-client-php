<?php

use Tests\TestCase;

uses(TestCase::class);

describe('Metadata Compatibility', function () {
    test('numeric fetch preserves duplicate column ordering', function () {
        $row = $this->db
            ->query('SELECT 10 AS name, 20 AS name, 30 AS type, 40 AS type, 50 AS notnull, 60 AS dflt_value, 70 AS pk')
            ->fetchSingle(LibSQL::LIBSQL_NUM);

        expect($row)->toBe([10, 20, 30, 40, 50, 60, 70]);
    });

    test('numeric fetch array preserves duplicate column ordering', function () {
        $rows = $this->db
            ->query('SELECT 1 AS name, 2 AS name, 3 AS type, 4 AS type UNION ALL SELECT 5, 6, 7, 8')
            ->fetchArray(LibSQL::LIBSQL_NUM);

        expect($rows)->toBe([
            [1, 2, 3, 4],
            [5, 6, 7, 8],
        ]);
    });

    test('numColumns and columnName do not execute the statement before fetch', function () {
        $this->db->execute('CREATE TABLE meta_once (id INTEGER PRIMARY KEY AUTOINCREMENT, a TEXT, b TEXT, c TEXT)');

        $res = $this->db->query(
            "INSERT INTO meta_once (a, b, c) VALUES (?, ?, ?) RETURNING id, a, b, c",
            ['one', 'two', 'three']
        );

        expect($res->numColumns())->toBe(4);
        $names = [];
        for ($i = 0; $i < 4; $i++) {
            $names[] = $res->columnName($i);
        }
        expect($names)->toBe(['id', 'a', 'b', 'c']);

        // Metadata inspection must not have executed the INSERT yet.
        $countBefore = $this->db->query('SELECT COUNT(*) FROM meta_once')->fetchSingle(LibSQL::LIBSQL_NUM)[0];
        expect($countBefore)->toBe(0);

        $rows = $res->fetchArray(LibSQL::LIBSQL_NUM);
        expect($rows)->toBe([[1, 'one', 'two', 'three']]);

        // Only the fetch executed the statement (once, not 6 times).
        $countAfter = $this->db->query('SELECT COUNT(*) FROM meta_once')->fetchSingle(LibSQL::LIBSQL_NUM)[0];
        expect($countAfter)->toBe(1);
    });

    test('numColumns, columnName, and columnType reuse cached metadata after fetch', function () {
        $this->db->execute('CREATE TABLE meta_after (id INTEGER PRIMARY KEY AUTOINCREMENT, a TEXT, b REAL)');

        $res = $this->db->query(
            "INSERT INTO meta_after (a, b) VALUES (?, ?) RETURNING id, a, b",
            ['hello', 3.5]
        );
        $rows = $res->fetchArray(LibSQL::LIBSQL_ASSOC);

        expect($rows)->toBe([['id' => 1, 'a' => 'hello', 'b' => 3.5]])
            ->and($res->numColumns())->toBe(3)
            ->and($res->columnName(0))->toBe('id')
            ->and($res->columnName(1))->toBe('a')
            ->and($res->columnName(2))->toBe('b')
            ->and($res->columnType(0))->toBe('Integer')
            ->and($res->columnType(1))->toBe('Text')
            ->and($res->columnType(2))->toBe('Real');

        $count = $this->db->query('SELECT COUNT(*) FROM meta_after')->fetchSingle(LibSQL::LIBSQL_NUM)[0];
        expect($count)->toBe(1);
    });

    test('repeated columnType calls execute at most once', function () {
        $this->db->execute('CREATE TABLE meta_types (id INTEGER PRIMARY KEY AUTOINCREMENT, a TEXT, b REAL)');

        $res = $this->db->query(
            "INSERT INTO meta_types (a, b) VALUES (?, ?) RETURNING id, a, b",
            ['hello', 2.5]
        );

        expect($res->columnType(0))->toBe('Integer')
            ->and($res->columnType(1))->toBe('Text')
            ->and($res->columnType(2))->toBe('Real')
            ->and($res->columnName(1))->toBe('a')
            ->and($res->numColumns())->toBe(3);

        $count = $this->db->query('SELECT COUNT(*) FROM meta_types')->fetchSingle(LibSQL::LIBSQL_NUM)[0];
        expect($count)->toBe(1);
    });
})->group('MetadataCompatibilityTest', 'Feature');

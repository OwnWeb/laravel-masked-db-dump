<?php

namespace BeyondCode\LaravelMaskedDumper\Tests;

use BeyondCode\LaravelMaskedDumper\DumpSchema;
use BeyondCode\LaravelMaskedDumper\LaravelMaskedDump;
use BeyondCode\LaravelMaskedDumper\LaravelMaskedDumpServiceProvider;
use BeyondCode\LaravelMaskedDumper\TableDefinitions\TableDefinition;
use Faker\Generator;
use Illuminate\Console\OutputStyle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;
use Spatie\Snapshots\MatchesSnapshots;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class DumperTest extends TestCase
{
    use MatchesSnapshots;

    protected function getPackageProviders($app)
    {
        return [LaravelMaskedDumpServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        // Setup default database to use sqlite :memory:
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
        $app['config']->set('database.connections.pgsql', [
            'driver'   => 'pgsql',
            'host'     => env('PGHOST', '127.0.0.1'),
            'port'     => env('PGPORT', '5432'),
            'database' => env('PGDATABASE', 'postgres'),
            'username' => env('PGUSER', 'postgres'),
            'password' => env('PGPASSWORD', ''),
        ]);
    }

    /** @test */
    public function it_can_dump_all_tables_without_modifications()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()->allTables();

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_can_mask_user_names()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->table('users', function (TableDefinition $table) {
                $table->mask('name');
            });

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_can_replace_columns_with_static_values()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->table('users', function (TableDefinition $table) {
                $table->replace('password', 'test');
            });

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_can_replace_columns_with_faker_values()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->table('users', function (TableDefinition $table, Generator $faker) {
                $faker->seed(1);
                $table->replace('email', $faker->safeEmail());
            });

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_can_dump_certain_tables_as_schema_only()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables();

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_does_remove_excluded_tables_from_allTables()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->exclude('users');

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_does_remove_excluded_array_of_tables_from_allTables()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->exclude(['users']);

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }
    /** @test */
    public function it_creates_chunked_insert_statements_for_a_table()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert(['name' => 'Marcel1', 'email' => 'marcel1@beyondco.de', 'password' => 'test',
                'created_at' => '2021-01-01 00:00:00', 'updated_at' => '2021-01-01 00:00:00',
            ]);
        DB::table('users')
            ->insert(['name' => 'Marcel2', 'email' => 'marcel2@beyondco.de', 'password' => 'test',
                'created_at' => '2021-01-01 00:00:00', 'updated_at' => '2021-01-01 00:00:00',
            ]);
        DB::table('users')
            ->insert(['name' => 'Marcel3', 'email' => 'marcel3@beyondco.de', 'password' => 'test',
                'created_at' => '2021-01-01 00:00:00', 'updated_at' => '2021-01-01 00:00:00',
            ]);
        DB::table('users')
            ->insert(['name' => 'Marcel4', 'email' => 'marcel4@beyondco.de', 'password' => 'test',
                'created_at' => '2021-01-01 00:00:00', 'updated_at' => '2021-01-01 00:00:00',
            ]);
        DB::table('users')
            ->insert(['name' => 'Marcel5', 'email' => 'marcel5@beyondco.de', 'password' => 'test',
                'created_at' => '2021-01-01 00:00:00', 'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->table('users', function($table) {
                return $table->outputInChunksOf(3);
            });

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_can_include_individual_unmodified_tables()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->include('users');

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_can_include_an_array_of_unmodified_tables()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->include(['users', 'migrations']);

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_still_includes_tables_with_repeated_use_of_include()
    {
        $this->loadLaravelMigrations();

        DB::table('users')
            ->insert([
                'name' => 'Marcel',
                'email' => 'marcel@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);

        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->include('users')
            ->include('migrations');

        $this->artisan('db:masked-dump', [
            'output' => $outputFile
        ]);

        $this->assertMatchesTextSnapshot(file_get_contents($outputFile));
    }

    /** @test */
    public function it_dumps_the_same_rows_when_querying_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $unchunkedDump = $this->dumpUsersTable(function (TableDefinition $table) {
        });
        $queryChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->queryInChunksOf(2);
        });

        $this->assertSame($unchunkedDump, $queryChunkedDump);
    }

    /** @test */
    public function it_combines_query_chunks_with_output_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $outputChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->outputInChunksOf(3);
        });
        $queryAndOutputChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->queryInChunksOf(2)->outputInChunksOf(3);
        });

        $this->assertSame($outputChunkedDump, $queryAndOutputChunkedDump);
    }

    /** @test */
    public function it_queries_the_table_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $usersSelects = [];
        DB::listen(function ($query) use (&$usersSelects) {
            if (str_contains($query->sql, 'from "users"')) {
                $usersSelects[] = $query->sql;
            }
        });

        $this->dumpUsersTable(function (TableDefinition $table) {
            $table->queryInChunksOf(2);
        });

        $this->assertCount(3, $usersSelects);
    }

    /** @test */
    public function it_keeps_the_limit_set_with_query_when_querying_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(3);

        foreach ([2, 0] as $limit) {
            $limitedDump = $this->dumpUsersTable(function (TableDefinition $table) use ($limit) {
                $table->query(function ($query) use ($limit) {
                    $query->limit($limit);
                });
            });
            $queryChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) use ($limit) {
                $table->queryInChunksOf(1)->query(function ($query) use ($limit) {
                    $query->limit($limit);
                });
            });

            $this->assertSame($limitedDump, $queryChunkedDump, "limit($limit)");
        }
    }

    /** @test */
    public function it_keeps_the_order_set_with_query_when_querying_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $orderedDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->query(function ($query) {
                $query->orderByDesc('id');
            });
        });
        $queryChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->queryInChunksOf(2)->query(function ($query) {
                $query->orderByDesc('id');
            });
        });

        $this->assertSame($orderedDump, $queryChunkedDump);
    }

    /** @test */
    public function it_keeps_the_offset_set_with_query_when_querying_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $offsetDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->query(function ($query) {
                $query->offset(3)->limit(5);
            });
        });
        $queryChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->queryInChunksOf(1)->query(function ($query) {
                $query->offset(3)->limit(5);
            });
        });

        $this->assertSame($offsetDump, $queryChunkedDump);
    }

    /** @test */
    public function it_reads_the_table_with_a_single_query_when_a_limit_is_set_with_query()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $usersSelects = [];
        DB::listen(function ($query) use (&$usersSelects) {
            if (str_contains($query->sql, 'from "users"')) {
                $usersSelects[] = $query->sql;
            }
        });

        $this->dumpUsersTable(function (TableDefinition $table) {
            $table->queryInChunksOf(1)->query(function ($query) {
                $query->limit(3);
            });
        });

        $this->assertCount(1, $usersSelects);
    }

    /** @test */
    public function it_keeps_a_top_level_or_where_when_querying_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(2);
        $this->insertUsers(1, 'B', 3);

        $orWhereQuery = function ($query) {
            $query->where('name', 'Marcel1')->orWhere('name', 'Marcel3B');
        };
        $orWhereDump = $this->dumpUsersTable(function (TableDefinition $table) use ($orWhereQuery) {
            $table->query($orWhereQuery);
        });
        $queryChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) use ($orWhereQuery) {
            $table->queryInChunksOf(1)->query($orWhereQuery);
        });

        $this->assertSame($orWhereDump, $queryChunkedDump);
    }

    /** @test */
    public function it_keeps_the_selected_columns_when_querying_in_chunks()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(3);

        $selectQuery = function ($query) {
            $query->select('name', 'email');
        };
        $selectedDump = $this->dumpUsersTable(function (TableDefinition $table) use ($selectQuery) {
            $table->query($selectQuery);
        });
        $queryChunkedDump = $this->dumpUsersTable(function (TableDefinition $table) use ($selectQuery) {
            $table->queryInChunksOf(1)->query($selectQuery);
        });

        $this->assertSame($selectedDump, $queryChunkedDump);
    }

    /** @test */
    public function it_keeps_the_permissions_of_the_previous_dump()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(1);

        $outputFile = base_path('test.sql');
        file_put_contents($outputFile, 'previous dump');
        chmod($outputFile, 0600);

        $this->dumpUsersTable(function (TableDefinition $table) {
        });

        $this->assertSame(0600, fileperms($outputFile) & 0777);
    }

    /** @test */
    public function it_queries_in_chunks_of_a_custom_key_column()
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->string('ulid')->primary();
            $table->string('name');
        });
        DB::table('devices')->insert([
            ['ulid' => '01J9C', 'name' => 'Third'],
            ['ulid' => '01J9A', 'name' => 'First'],
            ['ulid' => '01J9B', 'name' => 'Second'],
        ]);

        $outputFile = base_path('test.sql');
        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->include('devices')
            ->table('devices', function (TableDefinition $table) {
                $table->queryInChunksOf(2, 'ulid');
            });

        $this->artisan('db:masked-dump', ['output' => $outputFile]);

        $this->assertSame(
            "INSERT INTO `devices` (`ulid`, `name`) VALUES ('01J9A', 'First');" . PHP_EOL
            . "INSERT INTO `devices` (`ulid`, `name`) VALUES ('01J9B', 'Second');" . PHP_EOL
            . "INSERT INTO `devices` (`ulid`, `name`) VALUES ('01J9C', 'Third');" . PHP_EOL,
            file_get_contents($outputFile)
        );
    }

    /** @test */
    public function it_does_not_need_more_memory_when_the_table_grows()
    {
        $usersPerBatch = 2000;
        $nameLength = 2048;
        $maximumMemoryGrowthPerDumpGrowth = 0.25;

        if (! function_exists('memory_reset_peak_usage')) {
            $this->markTestSkipped('Measuring the peak memory of the dump alone requires PHP 8.2.');
        }

        $this->loadLaravelMigrations();
        $this->insertUsers($usersPerBatch, str_repeat('x', $nameLength));

        $outputFile = base_path('test.sql');
        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->include('users')
            ->table('users', function (TableDefinition $table) {
                $table->queryInChunksOf(100);
            });

        // The first dump loads the classes the command needs, which would otherwise count as dump memory.
        $this->dumpAndMeasurePeakMemory($outputFile);
        $peakMemoryForOneBatch = $this->dumpAndMeasurePeakMemory($outputFile);
        clearstatcache();
        $dumpSizeForOneBatch = filesize($outputFile);

        $this->insertUsers($usersPerBatch, str_repeat('x', $nameLength), $usersPerBatch + 1);
        $peakMemoryForTwoBatches = $this->dumpAndMeasurePeakMemory($outputFile);
        clearstatcache();
        $dumpSizeForTwoBatches = filesize($outputFile);

        $this->assertLessThan(
            ($dumpSizeForTwoBatches - $dumpSizeForOneBatch) * $maximumMemoryGrowthPerDumpGrowth,
            $peakMemoryForTwoBatches - $peakMemoryForOneBatch
        );
    }

    /** @test */
    public function it_writes_the_same_dump_gzipped()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(5);

        $outputFile = base_path('test.sql');
        $this->app['config']['masked-dump.default'] = DumpSchema::define()->allTables();

        $this->artisan('db:masked-dump', ['output' => $outputFile]);
        $this->artisan('db:masked-dump', ['output' => $outputFile, '--gzip' => true]);

        $this->assertSame(file_get_contents($outputFile), gzdecode(file_get_contents($outputFile . '.gz')));
    }

    /** @test */
    public function it_fails_loudly_when_the_dump_cannot_be_written()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(1);

        $schema = DumpSchema::define()->include('users');
        $schema->load();
        $dumper = new LaravelMaskedDump($schema, new OutputStyle(new ArrayInput([]), new BufferedOutput()));
        $readOnlyStream = fopen('php://memory', 'r');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Could not write the database dump');

        $dumper->dumpToStream($readOnlyStream);
    }

    /** @test */
    public function it_keeps_the_previous_dump_when_the_dump_fails()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(1);

        $outputFile = base_path('failed.sql');
        file_put_contents($outputFile, 'previous dump');
        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->allTables()
            ->table('users', function (TableDefinition $table) {
                $table->replace('name', function () {
                    throw new \RuntimeException('Replacement failed');
                });
            });

        try {
            $this->artisan('db:masked-dump', ['output' => $outputFile])->run();
            $this->fail('The dump should have failed.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Replacement failed', $exception->getMessage());
        }

        $this->assertSame('previous dump', file_get_contents($outputFile));
        $this->assertFileDoesNotExist($outputFile . '.part');
        unlink($outputFile);
    }

    /** @test */
    public function it_writes_an_empty_string_as_a_string_literal()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(1);

        $dump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->replace('name', '');
        });

        $this->assertSame(
            "INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `remember_token`, `created_at`, `updated_at`) "
            . "VALUES ('1', '', 'marcel1@beyondco.de', NULL, 'test', NULL, '2021-01-01 00:00:00', '2021-01-01 00:00:00');" . PHP_EOL,
            $dump
        );
    }

    /** @test */
    public function it_writes_booleans_as_literals_that_every_platform_accepts()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(1);

        $dump = $this->dumpUsersTable(function (TableDefinition $table) {
            $table->replace('name', true)->replace('password', false);
        });

        $this->assertSame(
            "INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `remember_token`, `created_at`, `updated_at`) "
            . "VALUES ('1', '1', 'marcel1@beyondco.de', NULL, '0', NULL, '2021-01-01 00:00:00', '2021-01-01 00:00:00');" . PHP_EOL,
            $dump
        );
    }

    /** @test */
    public function it_writes_empty_strings_booleans_and_bytes_that_postgresql_imports()
    {
        $connection = $this->postgresqlConnection();
        $connection->beginTransaction();

        try {
            $connection->statement('CREATE EXTENSION IF NOT EXISTS citext');
            $connection->statement('CREATE TABLE masked_dump_types (
                id bigserial PRIMARY KEY,
                active boolean,
                archived boolean,
                quantity integer,
                price numeric(10, 2),
                options jsonb,
                starts_at timestamptz,
                email citext,
                note text,
                comment text,
                picture bytea
            )');
            $connection->table('masked_dump_types')->insert([
                'active' => true,
                'archived' => false,
                'quantity' => 42,
                'price' => '12.50',
                'options' => json_encode(['quote' => "it's", 'backslash' => "a\\b\nc"]),
                'starts_at' => '2021-01-01 10:00:00+02',
                'email' => 'Marcel@BeyondCo.de',
                'note' => '',
                'comment' => null,
                'picture' => DB::raw("decode('00ff275c', 'hex')"),
            ]);
            $rowsBeforeDump = $this->selectRows($connection, 'masked_dump_types');

            $outputFile = base_path('test.sql');
            $this->app['config']['masked-dump.default'] = DumpSchema::define('pgsql')->include('masked_dump_types');
            $this->artisan('db:masked-dump', ['output' => $outputFile])->run();

            $connection->table('masked_dump_types')->delete();
            $connection->unprepared(file_get_contents($outputFile));

            $this->assertSame($rowsBeforeDump, $this->selectRows($connection, 'masked_dump_types'));
        } finally {
            $connection->rollBack();
        }
    }

    /** @test */
    public function it_masks_and_replaces_postgresql_bytea_columns()
    {
        $connection = $this->postgresqlConnection();
        $connection->beginTransaction();

        try {
            $connection->statement('CREATE TABLE masked_dump_files (id serial PRIMARY KEY, content bytea, thumbnail bytea)');
            $connection->table('masked_dump_files')->insert([
                'content' => DB::raw("decode('00ff', 'hex')"),
                'thumbnail' => DB::raw("decode('01', 'hex')"),
            ]);

            $outputFile = base_path('test.sql');
            $this->app['config']['masked-dump.default'] = DumpSchema::define('pgsql')
                ->include('masked_dump_files')
                ->table('masked_dump_files', function (TableDefinition $table) {
                    $table->mask('content')->replace('thumbnail', null);
                });
            $this->artisan('db:masked-dump', ['output' => $outputFile])->run();

            $this->assertSame(
                "INSERT INTO \"masked_dump_files\" (\"id\", \"content\", \"thumbnail\") VALUES ('1', decode('7878', 'hex'), NULL);" . PHP_EOL,
                file_get_contents($outputFile)
            );
        } finally {
            $connection->rollBack();
        }
    }

    /** @test */
    public function it_passes_the_same_faker_to_every_replaced_value_of_a_column()
    {
        $this->loadLaravelMigrations();
        $this->insertUsers(3);

        $fakers = [];
        $this->dumpUsersTable(function (TableDefinition $table) use (&$fakers) {
            $table->replace('name', function (Generator $faker) use (&$fakers) {
                $fakers[] = $faker;

                return $faker->name();
            });
        });

        $this->assertCount(3, $fakers);
        $this->assertSame($fakers[0], $fakers[1]);
        $this->assertSame($fakers[0], $fakers[2]);
    }

    protected function postgresqlConnection()
    {
        try {
            $connection = DB::connection('pgsql');
            $connection->getPdo();
        } catch (\Throwable $exception) {
            $this->markTestSkipped('No PostgreSQL server (set PGHOST, PGPORT, PGDATABASE, PGUSER, PGPASSWORD): ' . $exception->getMessage());
        }

        return $connection;
    }

    protected function selectRows($connection, string $tableName)
    {
        return $connection->table($tableName)->get()->map(function ($row) {
            return array_map(function ($value) {
                return is_resource($value) ? stream_get_contents($value) : $value;
            }, (array) $row);
        })->all();
    }

    protected function dumpAndMeasurePeakMemory(string $outputFile)
    {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $memoryBeforeDump = memory_get_usage();

        $this->artisan('db:masked-dump', ['output' => $outputFile])->run();

        return memory_get_peak_usage() - $memoryBeforeDump;
    }

    protected function insertUsers(int $count, string $nameSuffix = '', int $firstUserNumber = 1)
    {
        for ($userNumber = $firstUserNumber; $userNumber < $firstUserNumber + $count; $userNumber++) {
            DB::table('users')->insert([
                'name' => 'Marcel' . $userNumber . $nameSuffix,
                'email' => 'marcel' . $userNumber . '@beyondco.de',
                'password' => 'test',
                'created_at' => '2021-01-01 00:00:00',
                'updated_at' => '2021-01-01 00:00:00',
            ]);
        }
    }

    protected function dumpUsersTable(callable $tableDefinition)
    {
        $outputFile = base_path('test.sql');

        $this->app['config']['masked-dump.default'] = DumpSchema::define()
            ->include('users')
            ->table('users', $tableDefinition);

        $this->artisan('db:masked-dump', ['output' => $outputFile]);

        return file_get_contents($outputFile);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_documents')) {
            Schema::create('lead_documents', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('lead_id');
                $table->string('name');
                $table->string('file');
                $table->string('mime', 50)->nullable();
                $table->integer('size')->nullable();
                $table->dateTime('created')->nullable()->useCurrent();
                $table->integer('created_by_id')->nullable();
                $table->integer('dealer_id');

                $table->index('dealer_id');
                $table->index('lead_id');
            });
        }

        if (! Schema::hasTable('quote_templates')) {
            Schema::create('quote_templates', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('title');
                $table->integer('dealer_id');
                $table->string('status', 35)->default('active');
                $table->text('lines');

                $table->index('dealer_id');
            });
        }

        if (Schema::hasTable('quotes')) {
            Schema::table('quotes', function (Blueprint $table): void {
                if (! Schema::hasColumn('quotes', 'number')) {
                    $table->integer('number')->default(0)->after('id');
                }

                if (! Schema::hasColumn('quotes', 'version')) {
                    $table->integer('version')->default(1)->after('number');
                }

                if (! Schema::hasColumn('quotes', 'apr_id')) {
                    $table->integer('apr_id')->nullable()->after('note');
                }
            });

            DB::table('quotes')
                ->select(['id', 'xero_id'])
                ->where('number', 0)
                ->whereNotNull('xero_id')
                ->where('xero_id', '<>', '')
                ->orderBy('id')
                ->chunkById(500, function ($quotes): void {
                    foreach ($quotes as $quote) {
                        DB::table('quotes')
                            ->where('id', $quote->id)
                            ->update(['number' => (int) substr((string) $quote->xero_id, -1)]);
                    }
                });

            if (! Schema::hasIndex('quotes', 'quotes_dealer_number_version_unique')) {
                Schema::table('quotes', function (Blueprint $table): void {
                    $table->unique(
                        ['dealer_id', 'number', 'version'],
                        'quotes_dealer_number_version_unique',
                    );
                });
            }
        }

        if (Schema::hasTable('dealers') && ! Schema::hasColumn('dealers', 'quote')) {
            Schema::table('dealers', function (Blueprint $table): void {
                $table->string('quote', 2000)->default('{}')->after('invoice');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('quotes')) {
            Schema::table('quotes', function (Blueprint $table): void {
                if (Schema::hasIndex('quotes', 'quotes_dealer_number_version_unique')) {
                    $table->dropUnique('quotes_dealer_number_version_unique');
                }
            });

            Schema::table('quotes', function (Blueprint $table): void {
                $columns = array_values(array_filter(
                    ['apr_id', 'version', 'number'],
                    fn (string $column): bool => Schema::hasColumn('quotes', $column),
                ));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('dealers') && Schema::hasColumn('dealers', 'quote')) {
            Schema::table('dealers', function (Blueprint $table): void {
                $table->dropColumn('quote');
            });
        }

        Schema::dropIfExists('quote_templates');
        Schema::dropIfExists('lead_documents');
    }
};

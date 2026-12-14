<?php

namespace Tests\Feature;

use App\Console\Commands\ImportLegacyDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

final class LegacyEmailSchemaTest extends TestCase
{
    public function test_normalization_preserves_legacy_history_and_supports_manual_delivery_states_and_invoice_types(): void
    {
        Schema::create('emails', function (Blueprint $table): void {
            $table->id();
            $table->enum('status', ['unsent', 'sent', 'error', 'deleted'])->default('unsent');
            $table->enum('person_type', ['contact', 'lead', 'user'])->nullable();
            $table->string('c_c')->nullable();
            $table->text('content');
            $table->index(['status']);
        });
        foreach (['unsent', 'sent', 'error', 'deleted'] as $status) {
            DB::table('emails')->insert(['status' => $status, 'person_type' => 'contact', 'c_c' => null, 'content' => 'Legacy '.$status]);
        }
        $history = DB::table('emails')->orderBy('id')->get()->toArray();
        $migration = require database_path('migrations/2026_10_14_130000_normalize_correspondence_email_columns.php');
        $migration->up();
        self::assertEquals($history, DB::table('emails')->orderBy('id')->get()->toArray());
        $cc = json_encode(array_map(fn ($i) => str_repeat('a', 60).$i.'@example.test', range(1, 10)));
        $content = str_repeat('é', 40000);
        $id = DB::table('emails')->insertGetId(['status' => 'sending', 'person_type' => 'document', 'c_c' => $cc, 'content' => $content]);
        DB::table('emails')->where('id', $id)->update(['status' => 'unconfirmed']);
        $migration->up();
        $migration->down();
        $email = DB::table('emails')->find($id);
        self::assertSame('unconfirmed', $email->status);
        self::assertSame('document', $email->person_type);
        self::assertSame($cc, $email->c_c);
        self::assertSame($content, $email->content);
        $default = DB::table('emails')->insertGetId(['content' => 'Default']);
        self::assertSame('unsent', DB::table('emails')->find($default)->status);
        self::assertNull(DB::table('emails')->find($default)->person_type);
    }

    public function test_email_columns_are_normalized_before_copying_future_legacy_dumps(): void
    {
        $command = new ImportLegacyDatabase;
        $paths = (new ReflectionMethod($command, 'preImportMigrationPaths'))->invoke($command);
        self::assertContains(database_path('migrations/2026_10_14_130000_normalize_correspondence_email_columns.php'), $paths);
        $channelMigration = database_path('migrations/2026_12_14_130000_preserve_correspondence_channels.php');
        self::assertContains($channelMigration, $paths);

        Schema::create('emails', fn (Blueprint $table) => $table->id());
        $existing = DB::table('emails')->insertGetId([]);
        $migration = require $channelMigration;
        $migration->up();
        self::assertSame('email', DB::table('emails')->find($existing)->channel);
        $sms = DB::table('emails')->insertGetId(['channel' => 'sms', 'sender' => 'Workshop']);
        $migration->up();
        $this->assertDatabaseHas('emails', ['id' => $sms, 'channel' => 'sms', 'sender' => 'Workshop']);
    }
}

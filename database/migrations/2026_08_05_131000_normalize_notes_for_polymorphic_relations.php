<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('normalized_notes', function (Blueprint $table): void {
            $table->integer('id', autoIncrement: true);
            $table->integer('dealer_id');
            $table->string('notable_type', 50)->nullable();
            $table->integer('notable_id')->nullable();
            $table->text('content');
            $table->integer('author_user_id')->nullable();
            $table->string('author_name')->nullable();
            $table->string('type', 35)->default('general');
            $table->string('status', 35)->default('active');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->index(['notable_type', 'notable_id'], 'notes_notable_index');
            $table->index(['dealer_id', 'status'], 'notes_dealer_status_index');
        });

        Schema::create('legacy_note_quarantine', function (Blueprint $table): void {
            $table->id();
            $table->integer('legacy_note_id')->unique();
            $table->integer('dealer_id')->nullable();
            $table->string('reason');
            $table->json('payload');
            $table->timestamp('quarantined_at')->useCurrent();
        });

        $contactKeys = $this->entityKeys('contacts');
        $leadKeys = $this->entityKeys('leads');
        $vehicleKeys = $this->entityKeys('vehicles');
        $usersByName = DB::table('users')
            ->select(['id', 'dealer_id', 'name'])
            ->get()
            ->groupBy(fn (object $user): string => $this->key(
                (int) $user->dealer_id,
                mb_strtolower(trim((string) $user->name)),
            ));

        DB::table('notes')
            ->orderBy('id')
            ->chunkById(500, function ($notes) use ($contactKeys, $leadKeys, $vehicleKeys, $usersByName): void {
                foreach ($notes as $note) {
                    $dealerId = (int) $note->dealer_id;
                    $notableType = null;
                    $notableId = null;
                    $reason = null;
                    $legacyReference = trim((string) ($note->contact ?? ''));

                    if ((int) ($note->vehicle_id ?? 0) > 0) {
                        $vehicleId = (int) $note->vehicle_id;

                        if (isset($vehicleKeys[$this->key($dealerId, $vehicleId)])) {
                            $notableType = 'vehicle';
                            $notableId = $vehicleId;
                        } else {
                            $reason = 'invalid_vehicle_reference';
                        }
                    } elseif ($legacyReference !== '') {
                        $legacyId = ctype_digit($legacyReference) ? (int) $legacyReference : 0;
                        $matchesContact = $legacyId > 0
                            && isset($contactKeys[$this->key($dealerId, $legacyId)]);
                        $matchesLead = $legacyId > 0
                            && isset($leadKeys[$this->key($dealerId, $legacyId)]);

                        if ($matchesContact && ! $matchesLead) {
                            $notableType = 'contact';
                            $notableId = $legacyId;
                        } elseif ($matchesLead && ! $matchesContact) {
                            $notableType = 'lead';
                            $notableId = $legacyId;
                        } else {
                            $reason = $matchesContact && $matchesLead
                                ? 'ambiguous_contact_or_lead_reference'
                                : 'unresolved_contact_or_lead_reference';
                        }
                    }

                    $authorKey = $this->key(
                        $dealerId,
                        mb_strtolower(trim((string) ($note->by ?? ''))),
                    );
                    $matchingAuthors = $usersByName->get($authorKey, collect());
                    $authorUserId = $matchingAuthors->count() === 1
                        ? (int) $matchingAuthors->first()->id
                        : null;

                    DB::table('normalized_notes')->insert([
                        'id' => (int) $note->id,
                        'dealer_id' => $dealerId,
                        'notable_type' => $notableType,
                        'notable_id' => $notableId,
                        'content' => (string) $note->content,
                        'author_user_id' => $authorUserId,
                        'author_name' => trim((string) ($note->by ?? '')) ?: null,
                        'type' => (string) $note->type,
                        'status' => (string) $note->status,
                        'created_at' => $note->date,
                        'updated_at' => null,
                    ]);

                    if ($reason !== null) {
                        DB::table('legacy_note_quarantine')->insert([
                            'legacy_note_id' => (int) $note->id,
                            'dealer_id' => $dealerId ?: null,
                            'reason' => $reason,
                            'payload' => json_encode($note, JSON_THROW_ON_ERROR),
                        ]);
                    }
                }
            });

        Schema::drop('notes');
        Schema::rename('normalized_notes', 'notes');

        Schema::table('notes', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'notes_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('author_user_id', 'notes_author_user_id_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        // Legacy note references cannot be reconstructed without ambiguity.
    }

    /** @return array<string, true> */
    private function entityKeys(string $table): array
    {
        return DB::table($table)
            ->select(['id', 'dealer_id'])
            ->get()
            ->mapWithKeys(fn (object $entity): array => [
                $this->key((int) $entity->dealer_id, (int) $entity->id) => true,
            ])
            ->all();
    }

    private function key(int $dealerId, int|string $value): string
    {
        return $dealerId.':'.$value;
    }
};

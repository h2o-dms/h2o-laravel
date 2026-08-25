<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\Keyboards\SaveKeyboardRequest;
use App\Models\Keyboard;
use App\Models\VehicleExtra;
use App\Tenancy\DealerContext;
use App\Vehicles\VehicleStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class KeyboardController extends Controller
{
    public function index(DealerContext $dealerContext): Response
    {
        Gate::authorize('viewAny', Keyboard::class);

        $keyboards = Keyboard::query()
            ->forCurrentDealer()
            ->where('status', '!=', 'deleted')
            ->orderByRaw("status = 'active' desc")
            ->orderBy('name')
            ->get();
        $occupied = $this->occupiedPositions($dealerContext->id(), $keyboards->pluck('id'));

        return Inertia::render('App/Keyboards/Index', [
            'keyboards' => $keyboards->map(fn (Keyboard $keyboard): array => $this->data(
                $keyboard,
                $occupied->get($keyboard->getKey(), collect()),
            )),
            'can_create' => $keyboards->where('status', 'active')->count() < 2,
            'create_url' => route('app.keyboards.create'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Keyboard::class);

        return $this->formResponse('create', null, collect());
    }

    public function store(SaveKeyboardRequest $request, DealerContext $dealerContext): RedirectResponse
    {
        $keyboard = DB::transaction(function () use ($request, $dealerContext): Keyboard {
            $active = Keyboard::query()
                ->where('dealer_id', $dealerContext->id())
                ->where('status', 'active')
                ->lockForUpdate()
                ->count();

            if ($active >= 2) {
                throw ValidationException::withMessages([
                    'name' => 'A dealer can have a maximum of two active key boards.',
                ]);
            }

            return Keyboard::query()->create([
                'dealer_id' => $dealerContext->id(),
                'name' => $request->validated('name'),
                'positions' => $request->integer('positions'),
                'status' => 'active',
            ]);
        }, 3);

        return redirect()->route('app.keyboards.edit', $keyboard)
            ->with('status', 'Key board created successfully.');
    }

    public function edit(int $keyboard, DealerContext $dealerContext): Response
    {
        $keyboard = $this->findKeyboard($keyboard);
        Gate::authorize('view', $keyboard);
        $occupied = $this->occupiedPositions($dealerContext->id(), collect([$keyboard->getKey()]))
            ->get($keyboard->getKey(), collect());

        return $this->formResponse('edit', $keyboard, $occupied);
    }

    public function update(SaveKeyboardRequest $request, int $keyboard, DealerContext $dealerContext): RedirectResponse
    {
        $keyboard = $this->findKeyboard($keyboard);
        Gate::authorize('update', $keyboard);
        $occupied = $this->occupiedPositions($dealerContext->id(), collect([$keyboard->getKey()]))
            ->get($keyboard->getKey(), collect());
        $highestOccupied = (int) ($occupied->max() ?? 0);

        if ($request->integer('positions') < $highestOccupied) {
            throw ValidationException::withMessages([
                'positions' => "Position {$highestOccupied} is occupied. Move that key before reducing this board.",
            ]);
        }

        $keyboard->update([
            'name' => $request->validated('name'),
            'positions' => $request->integer('positions'),
        ]);

        return back()->with('status', 'Key board updated successfully.');
    }

    public function archive(int $keyboard, DealerContext $dealerContext): RedirectResponse
    {
        $keyboard = $this->findKeyboard($keyboard);
        Gate::authorize('archive', $keyboard);
        $occupied = $this->occupiedPositions($dealerContext->id(), collect([$keyboard->getKey()]))
            ->get($keyboard->getKey(), collect());

        if ($occupied->isNotEmpty()) {
            throw ValidationException::withMessages([
                'keyboard' => 'Move all current-stock vehicle keys before archiving this board.',
            ]);
        }

        $keyboard->update(['status' => 'inactive']);

        return redirect()->route('app.keyboards.index')->with('status', 'Key board archived.');
    }

    public function restore(int $keyboard): RedirectResponse
    {
        $keyboard = $this->findKeyboard($keyboard);
        Gate::authorize('restore', $keyboard);

        if (Keyboard::query()->forCurrentDealer()->where('status', 'active')->count() >= 2) {
            throw ValidationException::withMessages([
                'keyboard' => 'Archive an active key board before restoring this one.',
            ]);
        }

        $this->assertUniqueName($keyboard);
        $keyboard->update(['status' => 'active']);

        return redirect()->route('app.keyboards.edit', $keyboard)->with('status', 'Key board restored.');
    }

    private function findKeyboard(int $keyboard): Keyboard
    {
        return Keyboard::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($keyboard);
    }

    /** @param Collection<int, int> $keyboardIds */
    private function occupiedPositions(int $dealerId, Collection $keyboardIds): Collection
    {
        if ($keyboardIds->isEmpty()) {
            return collect();
        }

        return VehicleExtra::query()
            ->whereIn('key_location', $keyboardIds)
            ->where('key_position', '>', 0)
            ->whereHas('vehicle', fn ($query) => $query
                ->where('dealer_id', $dealerId)
                ->whereIn('status', VehicleStatus::inventoryCycleValues()))
            ->get(['key_location', 'key_position'])
            ->groupBy('key_location')
            ->map(fn (Collection $positions): Collection => $positions
                ->pluck('key_position')
                ->map(fn ($position): int => (int) $position)
                ->unique()
                ->sort()
                ->values());
    }

    private function formResponse(string $mode, ?Keyboard $keyboard, Collection $occupied): Response
    {
        return Inertia::render('App/Keyboards/Form', [
            'mode' => $mode,
            'keyboard' => $keyboard ? $this->data($keyboard, $occupied) : null,
            'action' => $keyboard ? route('app.keyboards.update', $keyboard) : route('app.keyboards.store'),
            'actions' => $keyboard ? [
                'can_update' => Gate::allows('update', $keyboard),
                'archive_url' => Gate::allows('archive', $keyboard) ? route('app.keyboards.archive', $keyboard) : null,
                'restore_url' => Gate::allows('restore', $keyboard) ? route('app.keyboards.restore', $keyboard) : null,
            ] : ['can_update' => true],
        ]);
    }

    private function data(Keyboard $keyboard, Collection $occupied): array
    {
        return [
            'id' => (int) $keyboard->getKey(),
            'name' => $keyboard->name,
            'positions' => (int) $keyboard->positions,
            'occupied_positions' => $occupied->all(),
            'occupied_count' => $occupied->count(),
            'available_count' => max(0, (int) $keyboard->positions - $occupied->count()),
            'status' => $keyboard->status === 'active' ? 'active' : 'inactive',
            'url' => route('app.keyboards.edit', $keyboard),
        ];
    }

    private function assertUniqueName(Keyboard $keyboard): void
    {
        if (Keyboard::query()
            ->where('dealer_id', $keyboard->dealer_id)
            ->where('status', 'active')
            ->whereKeyNot($keyboard->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $keyboard->name)])
            ->exists()) {
            throw ValidationException::withMessages(['name' => 'An active key board with this name already exists.']);
        }
    }
}

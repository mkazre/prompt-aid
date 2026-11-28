<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SavedPlace;
use App\Services\Rides\RideSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saved places (Home / Work / custom) + shuttle "Where to?" suggestions.
 * Owner-only: every query is scoped to the signed-in user.
 */
class SavedPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $places = SavedPlace::query()->where('user_id', $request->user()->id)
            ->orderByRaw("CASE kind WHEN 'home' THEN 0 WHEN 'work' THEN 1 ELSE 2 END")->orderBy('label')->get();

        return response()->json(['data' => $places->map->toApi()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $user = $request->user();

        if ($data['kind'] !== 'custom') {
            // Only one Home and one Work: saving again replaces it.
            $existing = SavedPlace::query()->where('user_id', $user->id)->where('kind', $data['kind'])->first();
            if ($existing) {
                $existing->update($data);

                return response()->json(['data' => $existing->fresh()->toApi(), 'message' => ucfirst($data['kind']).' updated.']);
            }
        }
        if (SavedPlace::query()->where('user_id', $user->id)->count() >= SavedPlace::MAX_PER_USER) {
            throw ValidationException::withMessages(['label' => 'You can save up to '.SavedPlace::MAX_PER_USER.' places. Remove one first.']);
        }
        $place = SavedPlace::query()->create($data + ['user_id' => $user->id]);

        return response()->json(['data' => $place->toApi(), 'message' => 'Place saved.'], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $place = SavedPlace::query()->where('user_id', $request->user()->id)->findOrFail($id);
        $data = $this->validated($request, partial: true);
        if (($data['kind'] ?? $place->kind) !== 'custom' && ($data['kind'] ?? null) !== null && $data['kind'] !== $place->kind) {
            // Moving a place to Home / Work replaces the old one.
            SavedPlace::query()->where('user_id', $place->user_id)->where('kind', $data['kind'])->whereKeyNot($place->id)->delete();
        }
        $place->update($data);

        return response()->json(['data' => $place->fresh()->toApi(), 'message' => 'Place updated.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        SavedPlace::query()->where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return response()->json(['message' => 'Place removed.']);
    }

    /** GET /api/rides/suggestions — "Where to?" list for the booking screen. */
    public function suggestions(Request $request, RideSuggestions $suggestions): JsonResponse
    {
        return response()->json(['data' => $suggestions->for($request->user())]);
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'kind' => [$partial ? 'sometimes' : 'nullable', Rule::in(SavedPlace::KINDS)],
            'label' => [$partial ? 'sometimes' : 'nullable', 'string', 'max:60'],
            'address' => [$req, 'string', 'max:255'],
            'lat' => [$req, 'numeric', 'between:-90,90'],
            'lng' => [$req, 'numeric', 'between:-180,180'],
            'icon' => ['nullable', 'string', 'max:30'],
        ]);
        if (! $partial) {
            $data['kind'] ??= 'custom';
        }
        if (array_key_exists('kind', $data) || ! $partial) {
            $kind = $data['kind'] ?? 'custom';
            $label = trim((string) ($data['label'] ?? ''));
            if ($label === '' && ! $partial) {
                $label = match ($kind) { 'home' => 'Home', 'work' => 'Work', default => RideSuggestions::shortLabel((string) $data['address']) };
            }
            if ($label !== '') {
                $data['label'] = mb_substr($label, 0, 60);
            }
        }

        return $data;
    }
}

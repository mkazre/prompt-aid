<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\SavedPlace;
use App\Services\Rides\RideSuggestions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Website: add / remove saved places (Shuttle trips page). Same rules as the app API. */
class SavedPlacesController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(SavedPlace::KINDS)],
            'label' => ['nullable', 'string', 'max:60'],
            'place_address' => ['required', 'string', 'max:255'],
            'place_lat' => ['required', 'numeric', 'between:-90,90'],
            'place_lng' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'place_lat.required' => 'Pick the address from the suggestions so we can place it on the map.',
        ]);
        $user = $request->user();
        $label = trim((string) ($data['label'] ?? '')) ?: match ($data['kind']) { 'home' => 'Home', 'work' => 'Work', default => RideSuggestions::shortLabel($data['place_address']) };
        $row = ['kind' => $data['kind'], 'label' => mb_substr($label, 0, 60), 'address' => $data['place_address'], 'lat' => $data['place_lat'], 'lng' => $data['place_lng']];

        if ($data['kind'] !== 'custom' && ($existing = SavedPlace::query()->where('user_id', $user->id)->where('kind', $data['kind'])->first())) {
            $existing->update($row);

            return back()->with('success', $label.' updated.');
        }
        if (SavedPlace::query()->where('user_id', $user->id)->count() >= SavedPlace::MAX_PER_USER) {
            return back()->with('error', 'You can save up to '.SavedPlace::MAX_PER_USER.' places. Remove one first.');
        }
        SavedPlace::query()->create($row + ['user_id' => $user->id]);

        return back()->with('success', $label.' saved.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        SavedPlace::query()->where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return back()->with('success', 'Place removed.');
    }
}

import { api } from '../api/client';

/**
 * Saved places (Home / Work / custom) and the shuttle "Where to?" suggestions
 * (backend: SavedPlaceController + App\Services\Rides\RideSuggestions).
 */
export type PlaceKind = 'home' | 'work' | 'custom';

export interface SavedPlace {
  id: number;
  kind: PlaceKind;
  label: string;
  address: string;
  lat: number;
  lng: number;
  icon: string;
}

export interface Suggestion {
  id: string;
  type: 'appointment' | 'saved' | 'clinic' | 'pharmacy' | 'recent';
  icon: string;
  label: string;
  sub?: string;
  address: string;
  lat: number;
  lng: number;
  kind?: PlaceKind;
  place_id?: number;
  appointment_id?: number;
  arrive_by?: string;
}

let cache: { at: number; data: Suggestion[] } | null = null;
const TTL = 60_000;

export async function getSuggestions(fresh = false): Promise<Suggestion[]> {
  if (!fresh && cache && Date.now() - cache.at < TTL) return cache.data;
  try {
    const { data } = await api.get('/rides/suggestions', { timeout: 8000 });
    const list: Suggestion[] = Array.isArray(data?.data) ? data.data : [];
    cache = { at: Date.now(), data: list };
    return list;
  } catch {
    return cache?.data ?? [];
  }
}

export function forgetSuggestions() {
  cache = null;
}

export async function listPlaces(): Promise<SavedPlace[]> {
  const { data } = await api.get('/saved-places');
  return data?.data ?? [];
}

export async function savePlace(input: { kind: PlaceKind; label?: string; address: string; lat: number; lng: number }): Promise<SavedPlace> {
  const { data } = await api.post('/saved-places', input);
  forgetSuggestions();
  return data.data;
}

export async function updatePlace(id: number, input: Partial<{ kind: PlaceKind; label: string; address: string; lat: number; lng: number }>): Promise<SavedPlace> {
  const { data } = await api.put(`/saved-places/${id}`, input);
  forgetSuggestions();
  return data.data;
}

export async function deletePlace(id: number): Promise<void> {
  await api.delete(`/saved-places/${id}`);
  forgetSuggestions();
}

/** Feather icon for a suggestion row. */
export function suggestionIcon(s: Pick<Suggestion, 'type' | 'kind' | 'icon'>): string {
  if (s.type === 'saved') return s.kind === 'home' ? 'home' : s.kind === 'work' ? 'briefcase' : 'star';
  if (s.type === 'appointment') return 'calendar';
  if (s.type === 'pharmacy') return 'shopping-bag';
  if (s.type === 'clinic') return 'plus-square';
  return 'clock';
}

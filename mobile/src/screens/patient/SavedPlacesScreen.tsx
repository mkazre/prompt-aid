import React, { useCallback, useState } from 'react';
import { Alert, FlatList, Platform, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { Feather } from '@expo/vector-icons';
import { apiErrorMessage } from '../../api/client';
import AddressAutocomplete, { GeoPoint } from '../../components/AddressAutocomplete';
import { PaButton, PaEmptyState } from '../../components/pa';
import { deletePlace, listPlaces, PlaceKind, SavedPlace, savePlace, updatePlace } from '../../services/places';
import { pa, paFonts } from '../../theme';

/**
 * Saved places: Home, Work and named places (dialysis centre, physio…).
 * They show first in the shuttle "Where to?" list (app and website).
 */
export default function SavedPlacesScreen({ navigation }: any) {
  const [places, setPlaces] = useState<SavedPlace[]>([]);
  const [loading, setLoading] = useState(false);
  const [adding, setAdding] = useState(false);
  const [kind, setKind] = useState<PlaceKind>('home');
  const [label, setLabel] = useState('');
  const [address, setAddress] = useState('');
  const [coords, setCoords] = useState<GeoPoint | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setPlaces(await listPlaces());
    } catch {
      /* keep the list */
    } finally {
      setLoading(false);
    }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  function startAdd(k: PlaceKind) {
    setKind(k);
    setLabel('');
    setAddress('');
    setCoords(null);
    setAdding(true);
  }

  async function add() {
    if (!coords) {
      Alert.alert('Pick an address', 'Choose the address from the suggestions (or use your current location) so we can find it on the map.');
      return;
    }
    setBusy(true);
    try {
      await savePlace({ kind, label: kind === 'custom' ? label.trim() || undefined : undefined, address, lat: coords.lat, lng: coords.lng });
      setAdding(false);
      load();
    } catch (e) {
      Alert.alert('Could not save', apiErrorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  function rename(p: SavedPlace) {
    Alert.prompt('Rename place', undefined, async (text) => {
      if (!text?.trim()) return;
      try {
        await updatePlace(p.id, { label: text.trim() });
        load();
      } catch (e) {
        Alert.alert('Could not rename', apiErrorMessage(e));
      }
    }, 'plain-text', p.label);
  }

  function remove(p: SavedPlace) {
    Alert.alert('Remove this place?', p.label, [
      { text: 'Keep', style: 'cancel' },
      {
        text: 'Remove',
        style: 'destructive',
        onPress: async () => {
          try {
            await deletePlace(p.id);
            load();
          } catch (e) {
            Alert.alert('Could not remove', apiErrorMessage(e));
          }
        },
      },
    ]);
  }

  const hasHome = places.some((p) => p.kind === 'home');
  const hasWork = places.some((p) => p.kind === 'work');

  return (
    <FlatList
      style={{ flex: 1, backgroundColor: pa.paper }}
      contentContainerStyle={{ padding: 16, paddingBottom: 60 }}
      data={places}
      keyExtractor={(p) => String(p.id)}
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}
      ListHeaderComponent={
        <View>
          <Text style={styles.intro}>Saved places show first when you book a shuttle — one tap and the price appears.</Text>
          {!adding ? (
            <View style={styles.quickRow}>
              {!hasHome ? <Quick icon="home" label="Add Home" onPress={() => startAdd('home')} /> : null}
              {!hasWork ? <Quick icon="briefcase" label="Add Work" onPress={() => startAdd('work')} /> : null}
              <Quick icon="plus" label="Add a place" onPress={() => startAdd('custom')} />
            </View>
          ) : (
            <View style={styles.addBox}>
              <Text style={styles.addTitle}>{kind === 'home' ? 'Home' : kind === 'work' ? 'Work' : 'New place'}</Text>
              {kind === 'custom' ? (
                <TextInput value={label} onChangeText={setLabel} placeholder="Name, e.g. Dialysis centre" placeholderTextColor={pa.muted2} style={styles.input} maxLength={60} />
              ) : null}
              <AddressAutocomplete value={address} onChange={(a, c) => { setAddress(a); setCoords(c); }} placeholder="Start typing the address" allowCurrentLocation />
              <PaButton title="Save" onPress={add} loading={busy} style={{ marginTop: 8 }} />
              <PaButton title="Cancel" variant="ghost" onPress={() => setAdding(false)} style={{ marginTop: 6 }} />
            </View>
          )}
        </View>
      }
      ListEmptyComponent={!loading && !adding ? <PaEmptyState message="No saved places yet." /> : null}
      renderItem={({ item: p }) => (
        <View style={styles.row}>
          <View style={styles.icon}>
            <Feather name={(p.kind === 'home' ? 'home' : p.kind === 'work' ? 'briefcase' : 'star') as any} size={16} color={pa.ink} />
          </View>
          <Pressable style={{ flex: 1 }} onPress={() => navigation.navigate('Rides', { screen: 'ShuttleRequest', params: { to: p.address, toLat: p.lat, toLng: p.lng } })}>
            <Text style={styles.label}>{p.label}</Text>
            <Text style={styles.sub} numberOfLines={2}>{p.address}</Text>
          </Pressable>
          {p.kind === 'custom' && Platform.OS === 'ios' ? (
            <Pressable onPress={() => rename(p)} hitSlop={10} style={{ padding: 4 }}>
              <Feather name="edit-2" size={16} color={pa.muted} />
            </Pressable>
          ) : null}
          <Pressable onPress={() => remove(p)} hitSlop={10} style={{ padding: 4 }} accessibilityLabel={`Remove ${p.label}`}>
            <Feather name="trash-2" size={16} color={pa.sats.red} />
          </Pressable>
        </View>
      )}
    />
  );
}

function Quick({ icon, label, onPress }: { icon: keyof typeof Feather.glyphMap; label: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [styles.quick, pressed && { opacity: 0.7 }]}>
      <Feather name={icon} size={15} color={pa.ink} />
      <Text style={styles.quickText}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  intro: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, marginBottom: 12, lineHeight: 18 },
  quickRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 14 },
  quick: { flexDirection: 'row', alignItems: 'center', gap: 6, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, paddingHorizontal: 12, paddingVertical: 9 },
  quickText: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  addBox: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, padding: 12, marginBottom: 14 },
  addTitle: { fontFamily: paFonts.black, fontSize: 16, color: pa.ink, marginBottom: 8 },
  input: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.paper, padding: 11, fontFamily: paFonts.regular, fontSize: 14, color: pa.ink, marginBottom: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, padding: 12, marginBottom: 8 },
  icon: { width: 34, height: 34, borderRadius: 17, alignItems: 'center', justifyContent: 'center', backgroundColor: pa.paper },
  label: { fontFamily: paFonts.bold, fontSize: 15, color: pa.ink },
  sub: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
});

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, Linking, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { Feather, Ionicons } from '@expo/vector-icons';
import * as Location from 'expo-location';
import { api } from '../../api/client';
import { PaEmptyState } from '../../components/pa';
import { pa, paFonts } from '../../theme';

type ClinicRow = {
  id: number;
  name: string;
  address: string | null;
  city: string | null;
  phone: string | null;
  lat: number | string | null;
  lng: number | string | null;
  specialties?: string[] | null;
};

function km(a: { lat: number; lng: number }, b: { lat: number; lng: number }) {
  const r = Math.PI / 180;
  const dLat = (b.lat - a.lat) * r;
  const dLng = (b.lng - a.lng) * r;
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) ** 2;
  return 6371 * 2 * Math.asin(Math.sqrt(h));
}

/**
 * Clinics & healthcare facilities (home card). Search by name; nearest first
 * when location is already allowed. Tap → that practice's doctors (Find care
 * filtered to the clinic); Call and Directions on each row.
 */
export default function ClinicsScreen({ navigation }: any) {
  const [rows, setRows] = useState<ClinicRow[]>([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [last, setLast] = useState(1);
  const [me, setMe] = useState<{ lat: number; lng: number } | null>(null);
  const seq = useRef(0);

  // Distance only when location is already allowed (never prompts here).
  useEffect(() => {
    (async () => {
      try {
        const perm = await Location.getForegroundPermissionsAsync();
        if (!perm.granted) return;
        const pos = await Location.getLastKnownPositionAsync();
        if (pos) setMe({ lat: pos.coords.latitude, lng: pos.coords.longitude });
      } catch {
        /* no distance */
      }
    })();
  }, []);

  const load = useCallback(async (p: number, q: string) => {
    const s = ++seq.current;
    setLoading(true);
    try {
      const { data } = await api.get('/clinics', { params: { page: p, ...(q.trim() ? { search: q.trim() } : {}) } });
      if (s !== seq.current) return;
      const list: ClinicRow[] = data.data ?? [];
      setRows((cur) => (p === 1 ? list : [...cur, ...list]));
      setPage(p);
      setLast(Number(data.meta?.last_page ?? 1));
    } catch {
      if (s === seq.current && p === 1) setRows([]);
    } finally {
      if (s === seq.current) setLoading(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { load(1, search); }, [load]));
  useEffect(() => {
    const t = setTimeout(() => load(1, search), 350);
    return () => clearTimeout(t);
  }, [search]);

  const withDistance = rows.map((c) => {
    const lat = Number(c.lat);
    const lng = Number(c.lng);
    const d = me && Number.isFinite(lat) && Number.isFinite(lng) && (lat !== 0 || lng !== 0) ? km(me, { lat, lng }) : null;
    return { ...c, d };
  });
  const sorted = me ? [...withDistance].sort((a, b) => (a.d ?? 1e9) - (b.d ?? 1e9)) : withDistance;

  return (
    <FlatList
      style={{ flex: 1, backgroundColor: pa.paper }}
      contentContainerStyle={{ padding: 16, paddingBottom: 48 }}
      data={sorted}
      keyExtractor={(c) => String(c.id)}
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={loading && page === 1} onRefresh={() => load(1, search)} />}
      onEndReachedThreshold={0.4}
      onEndReached={() => { if (!loading && page < last) load(page + 1, search); }}
      ListHeaderComponent={
        <View>
          <Text style={styles.intro}>Clinics, practices and day hospitals on Prompt Aid{me ? ' — nearest first' : ''}.</Text>
          <View style={styles.search}>
            <Ionicons name="search" size={18} color={pa.muted} />
            <TextInput value={search} onChangeText={setSearch} placeholder="Search clinics by name" placeholderTextColor={pa.muted2} style={styles.searchInput} returnKeyType="search" />
            {search ? (
              <Pressable onPress={() => setSearch('')} hitSlop={10}>
                <Ionicons name="close-circle" size={18} color={pa.muted} />
              </Pressable>
            ) : null}
          </View>
        </View>
      }
      ListEmptyComponent={loading ? <ActivityIndicator style={{ marginTop: 24 }} color={pa.ink} /> : <PaEmptyState message={search ? 'No clinics match your search.' : 'No clinics listed yet.'} />}
      ListFooterComponent={loading && page > 1 ? <ActivityIndicator style={{ marginVertical: 16 }} color={pa.ink} /> : null}
      renderItem={({ item: c }) => {
        const where = [c.address, c.city].filter(Boolean).join(', ');
        const hasPin = Number.isFinite(Number(c.lat)) && Number(c.lat) !== 0;
        return (
          <View style={styles.card}>
            <Pressable onPress={() => navigation.navigate('FindCare', { clinicId: c.id, clinicName: c.name })} style={styles.cardMain} accessibilityLabel={`${c.name} — see doctors`}>
              <View style={styles.icon}>
                <Feather name="plus-square" size={18} color={pa.ink} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.name}>{c.name}</Text>
                {where ? <Text style={styles.sub} numberOfLines={2}>{where}</Text> : null}
                {c.d != null ? <Text style={styles.dist}>{c.d < 1 ? `${Math.round(c.d * 1000)} m away` : `${c.d.toFixed(1)} km away`}</Text> : null}
              </View>
              <Feather name="chevron-right" size={18} color={pa.muted} />
            </Pressable>
            <View style={styles.actions}>
              <Pressable style={styles.action} onPress={() => navigation.navigate('FindCare', { clinicId: c.id, clinicName: c.name })}>
                <Feather name="users" size={14} color={pa.ink} />
                <Text style={styles.actionText}>Doctors</Text>
              </Pressable>
              {c.phone ? (
                <Pressable style={styles.action} onPress={() => Linking.openURL(`tel:${String(c.phone).replace(/[^0-9+]/g, '')}`)}>
                  <Feather name="phone" size={14} color={pa.ink} />
                  <Text style={styles.actionText}>Call</Text>
                </Pressable>
              ) : null}
              {hasPin ? (
                <Pressable style={styles.action} onPress={() => Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${c.lat},${c.lng}`)}>
                  <Feather name="map-pin" size={14} color={pa.ink} />
                  <Text style={styles.actionText}>Directions</Text>
                </Pressable>
              ) : null}
              {hasPin ? (
                <Pressable style={styles.action} onPress={() => navigation.getParent()?.navigate('Rides', { screen: 'ShuttleRequest', params: { to: [c.name, where].filter(Boolean).join(', '), toLat: Number(c.lat), toLng: Number(c.lng) } })}>
                  <Feather name="truck" size={14} color={pa.ink} />
                  <Text style={styles.actionText}>Shuttle</Text>
                </Pressable>
              ) : null}
            </View>
          </View>
        );
      }}
    />
  );
}

const styles = StyleSheet.create({
  intro: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, marginBottom: 10 },
  search: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, paddingHorizontal: 12, marginBottom: 14 },
  searchInput: { flex: 1, paddingVertical: 11, fontFamily: paFonts.regular, fontSize: 15, color: pa.ink },
  card: { backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 14, marginBottom: 10, overflow: 'hidden' },
  cardMain: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14 },
  icon: { width: 38, height: 38, borderRadius: 19, alignItems: 'center', justifyContent: 'center', backgroundColor: pa.paper },
  name: { fontFamily: paFonts.bold, fontSize: 15, color: pa.ink },
  sub: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
  dist: { fontFamily: paFonts.bold, fontSize: 12, color: pa.go, marginTop: 3 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, paddingHorizontal: 14, paddingBottom: 12 },
  action: { flexDirection: 'row', alignItems: 'center', gap: 5, borderWidth: 1, borderColor: pa.line, borderRadius: 999, paddingHorizontal: 11, paddingVertical: 6 },
  actionText: { fontFamily: paFonts.bold, fontSize: 12, color: pa.ink },
});

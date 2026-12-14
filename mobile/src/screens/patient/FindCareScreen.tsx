import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Image, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect } from '@react-navigation/native';
import { api } from '../../api/client';
import { Doctor, Partner } from '../../api/types';
import { Feather } from '@expo/vector-icons';
import { PaAvatar, PaBanner, PaChips, PaEmptyState, PaIconTile, PaRow, PaSearchBar, PaSection, PaSlot, PaTitle } from '../../components/pa';
import { pa, paFonts, paShadow } from '../../theme';
import WidgetHost from '../../widgets/WidgetHost';
import { TriagePromptModal } from '../../components/pa/triage-extras';
import { PaLiveStatus, navigateForEmergencyAction, openEmergencyLevel } from '../../components/pa/care-extras';
import { CareTab, STATUS_COLOURS, featureOn, useSiteContent } from '../../services/siteContent';

type Group = CareTab | 'video' | 'all';
const DOCTOR_GROUPS: Group[] = ['all', 'gp', 'dentists', 'specialists', 'video'];
const TABS: CareTab[] = ['gp', 'dentists', 'specialists', 'allied', 'radiology', 'laboratories'];

interface Filters {
  search: string;
  specialization: string | null;
  clinic: { id: number; name: string } | null;
}

/**
 * Doctor search. Accepts `search`, `specialization`, `clinicId`/`clinicName`
 * route params (from home widgets and the search bar) and the same filters
 * from the "find_care" widgets on this screen (specialities row, nearby
 * clinics). Active filters show as removable chips.
 *
 * Tabs (General Practitioners, Dentists, Specialists, Allied, Radiology,
 * Laboratories, Virtual consult) mirror the website's Find care landing
 * pages: doctor groups hit GET /doctors?group=…, the others GET /partners.
 * Search is by name and/or speciality only.
 */
export default function FindCareScreen({ navigation, route }: any) {
  const insets = useSafeAreaInsets();
  const [search, setSearch] = useState('');
  const [filters, setFilters] = useState<Filters>({ search: '', specialization: null, clinic: null });
  const [doctors, setDoctors] = useState<Doctor[]>([]);
  const [loading, setLoading] = useState(false);
  const content = useSiteContent();
  const [group, setGroup] = useState<Group>(route?.params?.group ?? 'all');
  const [partners, setPartners] = useState<Partner[]>([]);
  const [scaleOpen, setScaleOpen] = useState(false);
  const isDoctors = DOCTOR_GROUPS.includes(group);
  const [refreshKey, setRefreshKey] = useState(0);
  // Top-rated providers (moved here from the home page).
  const [topServices, setTopServices] = useState<{ kind: string; group: string; id: number; name: string; rating_avg: number; rating_count: number }[]>([]);
  useEffect(() => {
    api.get('/top-rated').then(({ data }) => setTopServices(data.services ?? [])).catch(() => undefined);
  }, [refreshKey]);
  const visibleTop = topServices.filter((sv) => (sv.group === 'pharmacy' ? featureOn(content, 'shop') : ['radiology', 'laboratories'].includes(sv.group) ? featureOn(content, 'labs') : true));
  const scrollRef = useRef<ScrollView>(null);
  const listY = useRef(0);

  const load = useCallback(async (f: Filters, g: Group) => {
    setLoading(true);
    try {
      const params: Record<string, string | number> = {};
      if (f.search) params.search = f.search;
      if (g !== 'all') params.group = g;
      if (DOCTOR_GROUPS.includes(g)) {
        if (f.specialization) params.specialization = f.specialization;
        if (f.clinic) params.clinic_id = f.clinic.id;
        const { data } = await api.get('/doctors', { params });
        setDoctors(data.data);
      } else {
        const { data } = await api.get('/partners', { params });
        setPartners(data.data);
      }
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (route?.params?.group) {
      setGroup(route.params.group);
      navigation.setParams({ group: undefined });
    }
  }, [route?.params?.group]);

  // Params pushed by widgets / the home search bar.
  const p = route?.params ?? {};
  useEffect(() => {
    if (p.search === undefined && p.specialization === undefined && p.clinicId === undefined) return;
    const next: Filters = {
      search: typeof p.search === 'string' ? p.search : '',
      specialization: p.specialization ?? null,
      clinic: p.clinicId ? { id: Number(p.clinicId), name: p.clinicName ?? 'Clinic' } : null,
    };
    setSearch(next.search);
    setFilters(next);
    navigation.setParams({ search: undefined, specialization: undefined, clinicId: undefined, clinicName: undefined });
  }, [p.search, p.specialization, p.clinicId]);

  useFocusEffect(useCallback(() => { load(filters, group); }, [load, filters, group]));

  function apply(next: Partial<Filters>) {
    const merged = { ...filters, ...next };
    setFilters(merged);
    // Jump down to the results so the filter visibly did something.
    setTimeout(() => scrollRef.current?.scrollTo({ y: Math.max(0, listY.current - 12), animated: true }), 150);
  }

  const chips = [
    filters.specialization ? { label: filters.specialization, clear: () => apply({ specialization: null }) } : null,
    filters.clinic ? { label: filters.clinic.name, clear: () => apply({ clinic: null }) } : null,
    filters.search ? { label: `"${filters.search}"`, clear: () => { setSearch(''); apply({ search: '' }); } } : null,
  ].filter(Boolean) as { label: string; clear: () => void }[];

  const groupOptions: { value: Group; label: string }[] = [
    { value: 'all', label: 'All' },
    ...TABS.filter((t) => featureOn(content, 'labs') || (t !== 'radiology' && t !== 'laboratories')).map((t) => ({ value: t as Group, label: content.care.tabs[t].label })),
    ...(featureOn(content, 'video') ? [{ value: 'video' as Group, label: 'Virtual consult' }] : []),
  ];

  return (
    <View style={styles.container}>
      <TriagePromptModal visible={scaleOpen} onDismiss={() => setScaleOpen(false)} onAction={(a) => navigateForEmergencyAction(navigation, a)} onLevel={(l) => openEmergencyLevel(navigation, l)} />
      <ScrollView
        ref={scrollRef}
        contentContainerStyle={{ paddingHorizontal: 20, paddingTop: insets.top + 14, paddingBottom: 40 }}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={() => { load(filters, group); setRefreshKey((k) => k + 1); }} />}
      >
        <PaTitle title="Find care" />

        {/* Opens search-as-you-type; picking a result comes back here with filters. */}
        <PaSearchBar
          onPress={() => navigation.navigate('Search', { initial: search || undefined })}
          placeholder={search || 'Search doctors, clinics, services'}
          style={{ marginBottom: 14 }}
        />

        <PaChips options={groupOptions} value={group} onChange={(g) => setGroup(g)} style={{ marginBottom: 16, marginHorizontal: -20 }} />

        <PaBanner
          tone="navy"
          icon="video"
          title={content.care.see_now_title}
          subtitle={content.care.see_now_text}
          onPress={() => setScaleOpen(true)}
          style={{ marginBottom: 16 }}
          right={
            <View style={styles.seeNowBtn}>
              <Text style={styles.seeNowBtnText}>Start</Text>
            </View>
          }
        />

        {/* Practitioner status colours (moved here from the home page). */}
        {content.home.status_note ? (
          <View style={styles.statusNote}>
            <View style={{ flexDirection: 'row', gap: 5 }}>
              {(['green', 'orange', 'red'] as const).map((c) => <View key={c} style={[styles.statusDot, { backgroundColor: STATUS_COLOURS[c].fg }]} />)}
            </View>
            <Text style={styles.statusNoteText}>{content.home.status_note}</Text>
          </View>
        ) : null}

        {group === 'all' && visibleTop.length ? (
          <View style={{ marginBottom: 8 }}>
            <PaSection title={content.home.top_services_heading} style={{ marginTop: 4 }} />
            {visibleTop.map((sv) => (
              <PaRow
                key={sv.kind}
                card
                icon={sv.group === 'pharmacy' ? 'shopping-bag' : ['radiology', 'laboratories'].includes(sv.group) ? 'activity' : 'award'}
                tone={sv.group === 'pharmacy' ? 'green' : ['radiology', 'laboratories'].includes(sv.group) ? 'blue' : 'amber'}
                title={sv.name}
                subtitle={`${sv.kind}${sv.rating_count ? ` · ★ ${sv.rating_avg.toFixed(1)} (${sv.rating_count})` : ''}`}
                onPress={() => (sv.group === 'pharmacy' ? navigation.getParent()?.navigate('Pharmacy') : setGroup(sv.group as Group))}
              />
            ))}
          </View>
        ) : null}

        <WidgetHost
          screen="find_care"
          refreshKey={refreshKey}
          style={{ marginBottom: 18 }}
          context={{
            onSpecialization: (name) => apply({ specialization: name }),
            onClinic: (clinic) => apply({ clinic }),
          }}
        />

        <View onLayout={(e) => { listY.current = e.nativeEvent.layout.y; }}>
          {chips.length ? (
            <View style={styles.chips}>
              {chips.map((c) => (
                <Pressable key={c.label} onPress={c.clear} style={styles.chip}>
                  <Text style={styles.chipText}>{c.label}</Text>
                  <Feather name="x" size={13} color="#fff" />
                </Pressable>
              ))}
            </View>
          ) : null}
          <View style={styles.listHead}>
            <Text style={styles.groupHeading}>{group === 'all' ? 'All providers' : group === 'video' ? content.care.virtual_heading : content.care.tabs[group].heading}</Text>
            <Text style={styles.count}>{isDoctors ? doctors.length : partners.length}{loading ? ' · loading…' : ''}</Text>
          </View>

          {isDoctors ? (
            doctors.length === 0 && !loading ? (
              <PaEmptyState message="No providers found." />
            ) : (
              doctors.map((d) => {
                const clinic = d.clinics?.[0]?.name;
                const open = () => navigation.navigate('DoctorDetail', { doctorId: d.id });
                return (
                  <Pressable key={d.id} onPress={open} style={({ pressed }) => [styles.card, pressed && { opacity: 0.92 }]}>
                    <View style={styles.cardTop}>
                      {d.avatar_url ? <Image source={{ uri: d.avatar_url }} style={styles.photo} /> : <PaAvatar name={d.name} size={52} />}
                      <View style={{ flex: 1 }}>
                        <Text style={styles.name} numberOfLines={1}>{d.name}</Text>
                        <Text style={styles.spec} numberOfLines={1}>{[d.specialization, clinic].filter(Boolean).join(' · ')}</Text>
                        <View style={styles.rating}>
                          <Feather name="star" size={13} color="#E0A100" />
                          <Text style={styles.ratingVal}>{d.rating_count ? d.rating_avg.toFixed(1) : 'New'}</Text>
                          {d.rating_count ? <Text style={styles.ratingCount}>· {d.rating_count} reviews</Text> : null}
                        </View>
                      </View>
                    </View>
                    <View style={styles.cardFooter}>
                      <View style={{ flex: 1, flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' }}>
                        {d.live_status ? (
                          <PaLiveStatus status={d.live_status} label={d.live_status_label} />
                        ) : (
                          <PaSlot label={d.is_accepting_appointments ? 'Taking bookings' : 'Not accepting'} active={d.is_accepting_appointments} />
                        )}
                        {d.offers_video ? <PaSlot label="Video" /> : null}
                        <PaSlot label={`R ${Math.round(d.consultation_fee)}`} />
                      </View>
                      <Pressable onPress={open} style={styles.bookBtn} hitSlop={6}>
                        <Text style={styles.bookText}>Book</Text>
                      </Pressable>
                    </View>
                  </Pressable>
                );
              })
            )
          ) : partners.length === 0 && !loading ? (
            <PaEmptyState message="Nothing listed here yet." />
          ) : (
            partners.map((pt) => (
              <View key={pt.id} style={styles.card}>
                <View style={styles.cardTop}>
                  <PaIconTile icon={group === 'radiology' ? 'aperture' : group === 'laboratories' ? 'droplet' : 'heart'} tone={group === 'radiology' ? 'violet' : group === 'laboratories' ? 'blue' : 'green'} size={52} />
                  <View style={{ flex: 1 }}>
                    <Text style={styles.name} numberOfLines={1}>{pt.company_name}</Text>
                    <Text style={styles.spec} numberOfLines={1}>{pt.service_type ?? pt.category}</Text>
                    {pt.rating_count ? (
                      <View style={styles.rating}>
                        <Feather name="star" size={13} color="#E0A100" />
                        <Text style={styles.ratingVal}>{pt.rating_avg.toFixed(1)}</Text>
                        <Text style={styles.ratingCount}>· {pt.rating_count} reviews</Text>
                      </View>
                    ) : null}
                  </View>
                </View>
                <View style={styles.cardFooter}>
                  <View style={{ flex: 1, flexDirection: 'row' }}>
                    <PaSlot label={pt.accepts_walk_ins ? 'Walk-in' : 'By appointment'} active={pt.accepts_walk_ins} />
                  </View>
                  {featureOn(content, 'shuttle') ? (
                    <Pressable onPress={() => navigation.getParent()?.navigate('Rides', { screen: 'ShuttleRequest', params: { to: pt.company_name } })} style={styles.ghostBtn} hitSlop={6}>
                      <Feather name="truck" size={13} color={pa.ink} />
                      <Text style={styles.ghostText}>Add shuttle</Text>
                    </Pressable>
                  ) : null}
                </View>
              </View>
            ))
          )}
        </View>
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: pa.paper },
  listHead: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', marginTop: 6, marginBottom: 10 },
  groupHeading: { flex: 1, fontFamily: paFonts.black, fontSize: 16, color: pa.ink },
  count: { fontFamily: paFonts.bold, fontSize: 12, color: pa.muted },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 10 },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: pa.ink, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  chipText: { fontFamily: paFonts.bold, fontSize: 12, color: '#fff' },
  card: { backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 18, padding: 16, marginBottom: 12, ...paShadow, shadowOpacity: 0.05 },
  cardTop: { flexDirection: 'row', gap: 14, alignItems: 'center' },
  photo: { width: 52, height: 52, borderRadius: 26, backgroundColor: pa.lineSoft },
  name: { fontFamily: paFonts.black, fontSize: 16, color: pa.ink },
  spec: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, marginTop: 2 },
  rating: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4 },
  ratingVal: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  ratingCount: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted2 },
  cardFooter: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 14 },
  bookBtn: { backgroundColor: pa.signal, borderRadius: 999, paddingHorizontal: 20, paddingVertical: 9, shadowColor: '#D0211C', shadowOpacity: 0.25, shadowRadius: 8, shadowOffset: { width: 0, height: 4 }, elevation: 3 },
  bookText: { fontFamily: paFonts.black, fontSize: 13, color: '#fff' },
  ghostBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, borderWidth: 1, borderColor: pa.line, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8 },
  ghostText: { fontFamily: paFonts.bold, fontSize: 12, color: pa.ink },
  seeNowBtn: { backgroundColor: pa.signal, paddingHorizontal: 14, paddingVertical: 9, borderRadius: 999 },
  seeNowBtnText: { fontFamily: paFonts.black, fontSize: 12, color: '#fff' },
  statusNote: { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 14, padding: 12, marginBottom: 6 },
  statusDot: { width: 9, height: 9, borderRadius: 5 },
  statusNoteText: { flex: 1, fontFamily: paFonts.regular, fontSize: 12, lineHeight: 17, color: pa.inkSoft },
});

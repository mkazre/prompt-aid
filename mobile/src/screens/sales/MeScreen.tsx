import React from 'react';
import { Alert, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../context/AuthContext';
import { PaAvatar, PaHero } from '../../components/pa';
import { pa, paFonts } from '../../theme';
import { Card, Page, Row, money, useLoad } from './kit';
import { Perf, bandColor } from './PerformanceScreen';

/** "Me": my numbers at a glance, self-service and account settings. */
export default function MeScreen({ navigation }: any) {
  const { user, logout } = useAuth();
  const f = user?.features ?? {};
  const showPerf = !!(f.scorecard || f.pipeline || f.commissions);
  const { data } = useLoad<Perf>(showPerf ? '/staff/performance' : null);

  return (
    <Page title="Me">
      <View>
        <PaHero style={{ marginBottom: 14 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
            <PaAvatar name={user?.name} size={56} />
            <View style={{ flex: 1 }}>
              <Text style={s.name} numberOfLines={1}>{user?.name}</Text>
              <Text style={s.sub} numberOfLines={1}>{user?.email}</Text>
              <Text style={s.tag}>Prompt Aid team</Text>
            </View>
          </View>
          {data ? (
            <View style={s.kpis}>
              {data.scorecard ? <Kpi label="Score" value={data.scorecard.score !== null ? String(data.scorecard.score) : '–'} color={bandColor(data.scorecard.band_color)} /> : null}
              {data.sales ? <Kpi label="Won this month" value={money(data.sales.won)} /> : null}
              {data.commission ? <Kpi label="Commission" value={money(data.commission.totals.month)} /> : null}
            </View>
          ) : null}
        </PaHero>
      </View>

      <View>
        <Card style={{ paddingVertical: 2 }}>
          {showPerf ? <Row icon="bar-chart-2" title="My performance" sub="Scorecard, sales target and commission" onPress={() => navigation.navigate('Performance')} /> : null}
          {f.ess ? <Row icon="briefcase" title="Payslips, leave & claims" sub="Employee self-service" onPress={() => navigation.navigate('SelfService')} /> : null}
          {f.field ? <Row icon="calendar" title="My visit history" sub="The last 60 days" onPress={() => navigation.navigate('Today', { screen: 'VisitHistory' })} /> : null}
          <Row icon="bell" title="Notifications" onPress={() => navigation.navigate('Notifications')} />
        </Card>
        <Card style={{ paddingVertical: 2 }}>
          <Row icon="lock" title="Login & security" sub="Password, PIN and fingerprint lock" onPress={() => navigation.navigate('Security')} />
          <Row icon="shield" title="Privacy & my data" onPress={() => navigation.navigate('Privacy')} />
          <Row icon="help-circle" title="Help & support" onPress={() => navigation.navigate('Support')} />
          <Row
            icon="log-out"
            title="Sign out"
            danger
            onPress={() => Alert.alert('Sign out?', undefined, [{ text: 'Cancel', style: 'cancel' }, { text: 'Sign out', style: 'destructive', onPress: logout }])}
          />
        </Card>
      </View>
    </Page>
  );
}

function Kpi({ label, value, color }: { label: string; value: string; color?: string }) {
  return (
    <View style={s.kpi}>
      <Text style={s.kpiLabel} numberOfLines={1}>{label}</Text>
      <Text style={[s.kpiValue, color ? { color } : null]} numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
    </View>
  );
}

const s = StyleSheet.create({
  name: { fontFamily: paFonts.black, fontSize: 20, color: '#fff' },
  sub: { fontFamily: paFonts.regular, fontSize: 13, color: 'rgba(255,255,255,0.75)' },
  tag: { alignSelf: 'flex-start', marginTop: 6, fontFamily: paFonts.bold, fontSize: 11, color: pa.beacon, backgroundColor: 'rgba(245,179,0,0.15)', paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  kpis: { flexDirection: 'row', gap: 8, marginTop: 16 },
  kpi: { flex: 1, backgroundColor: 'rgba(255,255,255,0.08)', borderRadius: 12, padding: 10 },
  kpiLabel: { fontFamily: paFonts.semibold, fontSize: 10, color: 'rgba(255,255,255,0.65)', textTransform: 'uppercase', letterSpacing: 0.5 },
  kpiValue: { fontFamily: paFonts.black, fontSize: 18, color: '#fff', marginTop: 2 },
});

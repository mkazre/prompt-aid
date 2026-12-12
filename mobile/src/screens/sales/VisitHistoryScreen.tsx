import React from 'react';
import { RefreshControl, ScrollView, Text } from 'react-native';
import { pa } from '../../theme';
import { Empty, k, Loading, day, useLoad } from './kit';
import { Visit, VisitCard } from './TodayScreen';

/** My visits over the last 60 days. */
export default function VisitHistoryScreen() {
  const { data, error, refreshing, reload } = useLoad<{ data: Visit[] }>('/staff/visits/history');
  let last = '';
  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: pa.paper }}
      contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}
    >
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : data.data.length ? (
        data.data.map((v) => {
          const d = day(v.planned_at);
          const head = d !== last ? <Text style={[k.section, { marginTop: last ? 14 : 0, marginBottom: 8 }]}>{d}</Text> : null;
          last = d;
          return (
            <React.Fragment key={v.id}>
              {head}
              <VisitCard v={v} busy={null} />
            </React.Fragment>
          );
        })
      ) : (
        <Empty icon="calendar" text="No visits in the last 60 days." />
      )}
    </ScrollView>
  );
}

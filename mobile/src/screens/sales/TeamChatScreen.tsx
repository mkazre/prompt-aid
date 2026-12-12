import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { ActionSheetIOS, ActivityIndicator, Alert, FlatList, KeyboardAvoidingView, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { useFocusEffect } from '@react-navigation/native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as DocumentPicker from 'expo-document-picker';
import { api, apiErrorMessage } from '../../api/client';
import { pa, paFonts } from '../../theme';
import { Btn, Chips, Field, k, Sheet, day, hhmm, openSigned, useAction } from './kit';

type Msg = { id: number; mine: boolean; user: { id: number; name: string } | null; body: string | null; removed: boolean; file: { name: string; id: number } | null; at: string | null; can_remove: boolean };
type Resp = { chat: { id: number; type: string; title: string; members: string[] }; policy: string; flag_reasons: Record<string, string>; data: Msg[]; has_more: boolean };

/** One team conversation. Messages are kept for oversight, like on the website. */
export default function TeamChatScreen({ navigation, route }: any) {
  const id: number = route.params.id;
  const insets = useSafeAreaInsets();
  const [msgs, setMsgs] = useState<Msg[] | null>(null);
  const [meta, setMeta] = useState<Omit<Resp, 'data' | 'has_more'> | null>(null);
  const [hasMore, setHasMore] = useState(false);
  const [older, setOlder] = useState(false);
  const [text, setText] = useState('');
  const [file, setFile] = useState<{ uri: string; name: string; mimeType?: string | null } | null>(null);
  const [sending, setSending] = useState(false);
  const [flagging, setFlagging] = useState<Msg | null>(null);
  const { run } = useAction();
  const list = useRef<FlatList<Msg>>(null);
  const prepending = useRef(false);
  const nearBottom = useRef(true);

  useLayoutEffect(() => {
    navigation.setOptions({ title: meta?.chat.title ?? route.params.title ?? 'Chat' });
  }, [meta, navigation, route.params.title]);

  const fetchLatest = useCallback(async () => {
    try {
      const { data } = await api.get<Resp>(`/staff/chats/${id}/messages`);
      setMeta({ chat: data.chat, policy: data.policy, flag_reasons: data.flag_reasons });
      setMsgs((cur) => {
        if (!cur) {
          setHasMore(data.has_more);
          return data.data;
        }
        // Merge: keep older pages, replace the newest window.
        const firstNew = data.data[0]?.id ?? Infinity;
        return [...cur.filter((m) => m.id < firstNew), ...data.data];
      });
    } catch (e) {
      if (!msgs) Alert.alert('Could not open chat', apiErrorMessage(e));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id]);

  useFocusEffect(
    useCallback(() => {
      fetchLatest();
      const t = setInterval(fetchLatest, 8000);
      return () => clearInterval(t);
    }, [fetchLatest]),
  );

  async function loadOlder() {
    if (!msgs?.length || older || !hasMore) return;
    setOlder(true);
    prepending.current = true;
    try {
      const { data } = await api.get<Resp>(`/staff/chats/${id}/messages`, { params: { before: msgs[0].id } });
      setMsgs((cur) => [...data.data, ...(cur ?? [])]);
      setHasMore(data.has_more);
    } catch {
      // ignore; user can scroll again
    } finally {
      setOlder(false);
    }
  }

  async function pick() {
    const r = await DocumentPicker.getDocumentAsync({ copyToCacheDirectory: true });
    if (!r.canceled && r.assets?.[0]) {
      const a = r.assets[0];
      if ((a.size ?? 0) > 10 * 1024 * 1024) return Alert.alert('File too big', 'Files can be up to 10 MB.');
      setFile({ uri: a.uri, name: a.name, mimeType: a.mimeType });
    }
  }

  async function send() {
    if (!text.trim() && !file) return;
    setSending(true);
    try {
      let res;
      if (file) {
        const form = new FormData();
        if (text.trim()) form.append('body', text.trim());
        form.append('file', { uri: file.uri, name: file.name, type: file.mimeType ?? 'application/octet-stream' } as any);
        res = await api.post<{ message: Msg }>(`/staff/chats/${id}/messages`, form, { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 60000 });
      } else {
        res = await api.post<{ message: Msg }>(`/staff/chats/${id}/messages`, { body: text.trim() });
      }
      setMsgs((cur) => [...(cur ?? []), res.data.message]);
      setText('');
      setFile(null);
      nearBottom.current = true;
      setTimeout(() => list.current?.scrollToEnd({ animated: true }), 100);
    } catch (e) {
      Alert.alert('Not sent', apiErrorMessage(e));
    } finally {
      setSending(false);
    }
  }

  function options(m: Msg) {
    if (m.removed) return;
    const acts: { label: string; fn: () => void; destructive?: boolean }[] = [];
    if (m.can_remove) {
      acts.push({
        label: 'Remove message',
        destructive: true,
        fn: async () => {
          const r = await run('rm', () => api.delete(`/staff/messages/${m.id}`));
          if (r) setMsgs((cur) => (cur ?? []).map((x) => (x.id === m.id ? { ...x, removed: true, body: null, file: null, can_remove: false } : x)));
        },
      });
    }
    if (!m.mine) acts.push({ label: 'Report to management', fn: () => setFlagging(m) });
    if (!acts.length) return;
    if (Platform.OS === 'ios') {
      ActionSheetIOS.showActionSheetWithOptions(
        { options: [...acts.map((a) => a.label), 'Cancel'], cancelButtonIndex: acts.length, destructiveButtonIndex: acts.findIndex((a) => a.destructive) },
        (i) => i < acts.length && acts[i].fn(),
      );
    } else {
      Alert.alert('Message', undefined, [...acts.map((a) => ({ text: a.label, style: a.destructive ? ('destructive' as const) : undefined, onPress: a.fn })), { text: 'Cancel', style: 'cancel' as const }]);
    }
  }

  const group = meta?.chat.type === 'department';

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: pa.paper }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={Platform.OS === 'ios' ? 90 : 0}>
      {!msgs ? (
        <ActivityIndicator color={pa.signal} style={{ marginTop: 40 }} />
      ) : (
        <FlatList
          ref={list}
          data={msgs}
          keyExtractor={(m) => String(m.id)}
          contentContainerStyle={{ padding: 14, paddingBottom: 10 }}
          onContentSizeChange={() => {
            if (prepending.current) {
              prepending.current = false;
              return;
            }
            if (nearBottom.current) list.current?.scrollToEnd({ animated: false });
          }}
          onScroll={(e) => {
            const { contentOffset, contentSize, layoutMeasurement } = e.nativeEvent;
            nearBottom.current = contentSize.height - contentOffset.y - layoutMeasurement.height < 120;
            if (contentOffset.y < 40) loadOlder();
          }}
          scrollEventThrottle={200}
          maintainVisibleContentPosition={{ minIndexForVisible: 0 }}
          ListHeaderComponent={
            <>
              {older ? <ActivityIndicator color={pa.signal} style={{ marginBottom: 10 }} /> : null}
              {meta && !hasMore ? (
                <View style={s.policy}>
                  <Feather name="shield" size={13} color={pa.muted} />
                  <Text style={[k.small, { flex: 1 }]}>{meta.policy}</Text>
                </View>
              ) : null}
            </>
          }
          ListEmptyComponent={<Text style={[k.muted, { textAlign: 'center', marginTop: 30 }]}>Say hello 👋</Text>}
          renderItem={({ item: m, index }) => {
            const prev = msgs[index - 1];
            const newDay = !prev || day(prev.at) !== day(m.at);
            const showName = group && !m.mine && (!prev || prev.user?.id !== m.user?.id || newDay);
            return (
              <>
                {newDay ? <Text style={s.day}>{day(m.at)}</Text> : null}
                <Pressable onLongPress={() => options(m)} delayLongPress={300} style={[s.bubbleWrap, m.mine ? { alignItems: 'flex-end' } : { alignItems: 'flex-start' }]}>
                  <View style={[s.bubble, m.mine ? s.mine : s.theirs, m.removed && s.removed]}>
                    {showName ? <Text style={s.name}>{m.user?.name}</Text> : null}
                    {m.removed ? (
                      <Text style={[s.text, { fontStyle: 'italic', color: pa.muted }]}>Message removed</Text>
                    ) : (
                      <>
                        {m.file ? (
                          <Pressable onPress={() => openSigned(`/staff/messages/${m.id}/file-link`)} style={[s.file, m.mine && { backgroundColor: 'rgba(255,255,255,0.16)' }]}>
                            <Feather name="paperclip" size={14} color={m.mine ? '#fff' : pa.ink} />
                            <Text style={[s.fileName, m.mine && { color: '#fff' }]} numberOfLines={1}>{m.file.name}</Text>
                          </Pressable>
                        ) : null}
                        {m.body ? <Text style={[s.text, m.mine && { color: '#fff' }]}>{m.body}</Text> : null}
                      </>
                    )}
                    <Text style={[s.time, m.mine && { color: 'rgba(255,255,255,0.7)' }]}>{hhmm(m.at)}</Text>
                  </View>
                </Pressable>
              </>
            );
          }}
        />
      )}

      <View style={[s.composer, { paddingBottom: Math.max(insets.bottom, 10) }]}>
        {file ? (
          <View style={s.attached}>
            <Feather name="paperclip" size={14} color={pa.ink} />
            <Text style={[k.small, { flex: 1, color: pa.ink }]} numberOfLines={1}>{file.name}</Text>
            <Pressable onPress={() => setFile(null)} hitSlop={8}><Feather name="x" size={16} color={pa.muted} /></Pressable>
          </View>
        ) : null}
        <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 8 }}>
          <Pressable onPress={pick} style={s.round} hitSlop={6} accessibilityLabel="Attach a file">
            <Feather name="paperclip" size={18} color={pa.ink} />
          </Pressable>
          <TextInput value={text} onChangeText={setText} placeholder="Message" placeholderTextColor={pa.muted2} multiline style={s.input} maxLength={4000} />
          <Pressable onPress={send} disabled={sending || (!text.trim() && !file)} style={[s.round, s.send, (sending || (!text.trim() && !file)) && { opacity: 0.5 }]} accessibilityLabel="Send">
            {sending ? <ActivityIndicator color="#fff" size="small" /> : <Feather name="send" size={17} color="#fff" />}
          </Pressable>
        </View>
      </View>

      {flagging && meta ? <FlagSheet msg={flagging} reasons={meta.flag_reasons} onClose={() => setFlagging(null)} /> : null}
    </KeyboardAvoidingView>
  );
}

function FlagSheet({ msg, reasons, onClose }: { msg: Msg; reasons: Record<string, string>; onClose: () => void }) {
  const { busy, run } = useAction();
  const [reason, setReason] = useState<string | null>(null);
  const [note, setNote] = useState('');
  async function save() {
    if (!reason) return Alert.alert('Almost there', 'Pick a reason.');
    const r = await run('flag', () => api.post(`/staff/messages/${msg.id}/flag`, { reason, note: note.trim() || undefined }), 'Reported');
    if (r) onClose();
  }
  return (
    <Sheet visible title="Report this message" onClose={onClose} footer={<Btn title="Send report" onPress={save} busy={busy === 'flag'} />}>
      <Text style={[k.muted, { marginBottom: 10 }]} numberOfLines={3}>“{msg.body ?? msg.file?.name}”</Text>
      <Chips value={reason} options={Object.entries(reasons).map(([key, label]) => ({ key, label }))} onChange={setReason} />
      <View style={{ height: 12 }} />
      <Field label="Anything to add (optional)" value={note} onChangeText={setNote} multiline />
      <Text style={k.small}>Only management sees reports. The sender is not told who reported it.</Text>
    </Sheet>
  );
}

const s = StyleSheet.create({
  policy: { flexDirection: 'row', gap: 6, padding: 10, marginBottom: 12, borderRadius: 12, backgroundColor: pa.lineSoft },
  day: { alignSelf: 'center', fontFamily: paFonts.semibold, fontSize: 11, color: pa.muted, backgroundColor: pa.lineSoft, paddingHorizontal: 10, paddingVertical: 3, borderRadius: 999, marginVertical: 10 },
  bubbleWrap: { marginBottom: 6 },
  bubble: { maxWidth: '82%', borderRadius: 18, paddingHorizontal: 13, paddingVertical: 8 },
  mine: { backgroundColor: pa.navy, borderBottomRightRadius: 6 },
  theirs: { backgroundColor: pa.surface, borderBottomLeftRadius: 6, borderWidth: 1, borderColor: pa.lineSoft },
  removed: { backgroundColor: pa.lineSoft, borderColor: pa.lineSoft },
  name: { fontFamily: paFonts.bold, fontSize: 12, color: pa.info, marginBottom: 2 },
  text: { fontFamily: paFonts.regular, fontSize: 15, lineHeight: 21, color: pa.ink },
  time: { fontFamily: paFonts.medium, fontSize: 10, color: pa.muted2, alignSelf: 'flex-end', marginTop: 2 },
  file: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 10, paddingVertical: 8, borderRadius: 10, backgroundColor: pa.lineSoft, marginBottom: 4 },
  fileName: { fontFamily: paFonts.semibold, fontSize: 13, color: pa.ink, maxWidth: 200 },
  composer: { paddingHorizontal: 12, paddingTop: 8, backgroundColor: pa.surface, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: pa.line, gap: 6 },
  attached: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 10, paddingVertical: 6, borderRadius: 10, backgroundColor: pa.lineSoft },
  round: { width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center', backgroundColor: pa.lineSoft },
  send: { backgroundColor: pa.signal },
  input: { flex: 1, minHeight: 40, maxHeight: 120, borderRadius: 20, paddingHorizontal: 14, paddingTop: 10, paddingBottom: 10, backgroundColor: pa.paper, borderWidth: 1, borderColor: pa.line, fontFamily: paFonts.regular, fontSize: 15, color: pa.ink },
});

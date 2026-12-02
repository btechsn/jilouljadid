"use client";

import { FormEvent, useCallback, useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";

import { api } from "@/lib/api";
import { cn } from "@/lib/utils";
import { useAuth } from "@/hooks/useAuth";

type ChatUser = { id: string; name: string };
type ChatMessage = { id: string; body: string; created_at: string; user: ChatUser };
type ChatRoom = {
  id: string;
  kind?: "section" | "dm";
  title: string;
  section: string;
  peer_id?: string;
  unread_count: number;
  last_message: { body: string; created_at: string; user: ChatUser } | null;
};

export function MemberChatPanel({
  onUnreadChange,
}: {
  onUnreadChange?: (total: number) => void;
}) {
  const t = useTranslations("auth");
  const { user } = useAuth();
  const [rooms, setRooms] = useState<ChatRoom[]>([]);
  const [activeId, setActiveId] = useState<string | null>(null);
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [body, setBody] = useState("");
  const [loading, setLoading] = useState(true);
  const [sending, setSending] = useState(false);
  const [error, setError] = useState("");
  const [memberQuery, setMemberQuery] = useState("");
  const [members, setMembers] = useState<ChatUser[]>([]);
  const [picking, setPicking] = useState(false);
  const bottomRef = useRef<HTMLDivElement | null>(null);
  const lastStamp = useRef<string | null>(null);
  const activeIdRef = useRef<string | null>(null);

  useEffect(() => {
    activeIdRef.current = activeId;
  }, [activeId]);

  const loadRooms = useCallback(async (showError = false) => {
    try {
      const response = await api.get<ChatRoom[]>("/community/discussions");
      const payload = response as { data?: ChatRoom[] | { data?: ChatRoom[] }; meta?: { unread_total?: number } };
      const list = Array.isArray(payload.data)
        ? payload.data
        : Array.isArray((payload.data as any)?.data)
          ? (payload.data as any).data
          : [];
      const roomsList = list as ChatRoom[];
      setRooms(roomsList);
      setError("");
      const total =
        Number(payload.meta?.unread_total) ||
        roomsList.reduce((sum, room) => sum + (room.unread_count || 0), 0);
      onUnreadChange?.(total);
      if (!activeIdRef.current && roomsList.length) {
        setActiveId(roomsList[0].id);
      }
    } catch {
      if (showError) setError(t("chatLoadError"));
    } finally {
      setLoading(false);
    }
  }, [onUnreadChange, t]);

  const loadMessages = useCallback(
    async (discussionId: string, incremental = false) => {
      try {
        const qs = incremental && lastStamp.current ? `?after=${encodeURIComponent(lastStamp.current)}` : "";
        const response = await api.get<{ data: ChatMessage[] }>(`/community/discussions/${discussionId}/messages${qs}`);
        const rows = (response.data as any)?.data ?? response.data ?? [];
        const list = Array.isArray(rows) ? rows : [];
        if (incremental) {
          if (list.length) {
            setMessages((current) => {
              const ids = new Set(current.map((m) => m.id));
              return [...current, ...list.filter((m) => !ids.has(m.id))];
            });
            lastStamp.current = list[list.length - 1]?.created_at ?? lastStamp.current;
          }
        } else {
          setMessages(list);
          lastStamp.current = list[list.length - 1]?.created_at ?? null;
        }
        void loadRooms(false);
      } catch {
        if (!incremental) setError(t("chatLoadError"));
      }
    },
    [loadRooms, t],
  );

  const searchMembers = useCallback(
    async (query: string) => {
      try {
        const response = await api.get<ChatUser[]>(`/community/discussions/members?q=${encodeURIComponent(query)}`);
        const rows = (response.data as any)?.data ?? response.data ?? [];
        setMembers(Array.isArray(rows) ? rows : []);
      } catch {
        setMembers([]);
      }
    },
    [],
  );

  useEffect(() => {
    void loadRooms(true);
    const timer = window.setInterval(() => void loadRooms(false), 12000);
    return () => window.clearInterval(timer);
  }, [loadRooms]);

  useEffect(() => {
    if (!activeId) return;
    lastStamp.current = null;
    void loadMessages(activeId, false);
    const timer = window.setInterval(() => void loadMessages(activeId, true), 4000);
    return () => window.clearInterval(timer);
  }, [activeId, loadMessages]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: "smooth" });
  }, [messages]);

  useEffect(() => {
    if (!picking) return;
    const timer = window.setTimeout(() => void searchMembers(memberQuery.trim()), 250);
    return () => window.clearTimeout(timer);
  }, [memberQuery, picking, searchMembers]);

  const openDirect = async (member: ChatUser) => {
    setError("");
    try {
      const response = await api.post<{ data: ChatRoom }>("/community/discussions/direct", { user_id: member.id });
      const room = (response.data as any)?.data ?? response.data;
      if (room?.id) {
        setPicking(false);
        setMemberQuery("");
        setMembers([]);
        await loadRooms(false);
        setActiveId(room.id);
      }
    } catch {
      setError(t("chatDirectError"));
    }
  };

  const send = async (event: FormEvent) => {
    event.preventDefault();
    if (!activeId || !body.trim() || sending) return;
    setSending(true);
    setError("");
    try {
      const response = await api.post<{ data: ChatMessage }>(`/community/discussions/${activeId}/messages`, {
        body: body.trim(),
      });
      const message = (response.data as any)?.data ?? response.data;
      if (message?.id) {
        setMessages((current) => [...current, message]);
        lastStamp.current = message.created_at;
      }
      setBody("");
      void loadRooms(false);
    } catch {
      setError(t("chatSendError"));
    } finally {
      setSending(false);
    }
  };

  if (loading) {
    return <div className="h-72 animate-pulse rounded-2xl bg-[#f3f4f6]" />;
  }

  const active = rooms.find((room) => room.id === activeId) ?? rooms[0] ?? null;

  return (
    <div>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="font-sans text-2xl font-extrabold text-content">{t("sectionChat")}</h2>
          <p className="mt-2 text-sm text-content-secondary">{t("sectionChatLedeMember")}</p>
        </div>
        <button
          type="button"
          onClick={() => {
            setPicking((value) => !value);
            setMemberQuery("");
            setMembers([]);
          }}
          className="inline-flex h-10 items-center justify-center rounded-full bg-brand-900 px-4 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800"
        >
          {picking ? t("chatCancelDirect") : t("chatNewDirect")}
        </button>
      </div>

      {picking ? (
        <div className="mt-4 rounded-2xl bg-[#f8f9fa] p-4 ring-1 ring-black/5">
          <label className="block text-sm font-bold text-content" htmlFor="dm-member-search">
            {t("chatFindMember")}
          </label>
          <input
            id="dm-member-search"
            value={memberQuery}
            onChange={(event) => setMemberQuery(event.target.value)}
            placeholder={t("chatFindMemberPlaceholder")}
            className="mt-2 h-11 w-full rounded-full border border-black/10 bg-white px-4 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-gold-300/50"
          />
          <ul className="mt-3 max-h-48 space-y-1 overflow-y-auto">
            {members.length === 0 ? (
              <li className="px-2 py-2 text-sm text-content-secondary">{t("chatNoMembers")}</li>
            ) : (
              members.map((member) => (
                <li key={member.id}>
                  <button
                    type="button"
                    onClick={() => void openDirect(member)}
                    className="flex w-full items-center rounded-xl bg-white px-3 py-2 text-start text-sm font-semibold text-content hover:bg-gold-100/60"
                  >
                    {member.name}
                  </button>
                </li>
              ))
            )}
          </ul>
        </div>
      ) : null}

      {!rooms.length ? (
        <p className="mt-6 text-sm text-content-secondary">{t("chatEmptyRooms")}</p>
      ) : (
        <div className="mt-6 grid gap-4 lg:grid-cols-[minmax(0,0.38fr)_minmax(0,0.62fr)]">
          <ul className="max-h-[28rem] space-y-2 overflow-y-auto rounded-2xl bg-[#f8f9fa] p-2">
            {rooms.map((room) => (
              <li key={room.id}>
                <button
                  type="button"
                  onClick={() => setActiveId(room.id)}
                  className={cn(
                    "flex w-full items-start justify-between gap-2 rounded-xl px-3 py-3 text-start transition",
                    room.id === active?.id ? "bg-brand-800 text-white" : "bg-white text-content hover:bg-white/80",
                  )}
                >
                  <span className="min-w-0">
                    <span className="block truncate text-sm font-bold">{room.section}</span>
                    <span className={cn("mt-0.5 block text-[10px] font-semibold uppercase tracking-wide", room.id === active?.id ? "text-white/70" : "text-content-secondary")}>
                      {room.kind === "dm" ? t("chatKindDirect") : t("chatKindSection")}
                    </span>
                    <span className={cn("mt-1 block truncate text-xs", room.id === active?.id ? "text-white/80" : "text-content-secondary")}>
                      {room.last_message
                        ? `${room.last_message.user?.name?.split(" ")[0] || ""}: ${room.last_message.body}`
                        : t("chatNoMessages")}
                    </span>
                  </span>
                  {room.unread_count > 0 ? (
                    <span className="inline-flex min-w-5 shrink-0 items-center justify-center rounded-full bg-gold-300 px-1.5 text-[11px] font-bold text-brand-950">
                      {room.unread_count > 99 ? "99+" : room.unread_count}
                    </span>
                  ) : null}
                </button>
              </li>
            ))}
          </ul>

          {active ? (
            <div className="flex h-[28rem] flex-col rounded-2xl bg-[#f8f9fa] ring-1 ring-black/5">
              <div className="border-b border-black/5 px-4 py-3">
                <p className="text-sm font-extrabold text-content">{active.section}</p>
                <p className="text-xs text-content-secondary">
                  {active.kind === "dm" ? t("chatDirectHint") : t("chatLiveHint")}
                </p>
              </div>
              <div className="flex-1 space-y-3 overflow-y-auto px-4 py-3">
                {messages.length === 0 ? (
                  <p className="text-sm text-content-secondary">{t("chatNoMessages")}</p>
                ) : (
                  messages.map((message) => {
                    const mine = message.user?.id === user?.id;
                    return (
                      <div key={message.id} className={cn("flex", mine ? "justify-end" : "justify-start")}>
                        <div
                          className={cn(
                            "max-w-[85%] rounded-2xl px-3 py-2 text-sm",
                            mine ? "bg-brand-800 text-white" : "bg-white text-content ring-1 ring-black/5",
                          )}
                        >
                          {!mine && active.kind !== "dm" ? (
                            <p className="mb-1 text-[11px] font-bold opacity-80">{message.user?.name}</p>
                          ) : null}
                          <p className="whitespace-pre-wrap break-words">{message.body}</p>
                          <p className={cn("mt-1 text-[10px]", mine ? "text-white/70" : "text-content-secondary")}>
                            {new Intl.DateTimeFormat(undefined, { hour: "2-digit", minute: "2-digit" }).format(
                              new Date(message.created_at),
                            )}
                          </p>
                        </div>
                      </div>
                    );
                  })
                )}
                <div ref={bottomRef} />
              </div>
              <form onSubmit={send} className="flex gap-2 border-t border-black/5 p-3">
                <input
                  value={body}
                  onChange={(event) => setBody(event.target.value)}
                  placeholder={t("chatPlaceholder")}
                  className="h-11 flex-1 rounded-full border border-black/10 bg-white px-4 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-gold-300/50"
                  maxLength={2000}
                />
                <button
                  type="submit"
                  disabled={sending || !body.trim()}
                  className="inline-flex h-11 items-center justify-center rounded-full bg-brand-900 px-5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800 disabled:opacity-50"
                >
                  {t("chatSend")}
                </button>
              </form>
            </div>
          ) : null}
        </div>
      )}
      {error ? <p className="mt-3 text-sm text-red-700">{error}</p> : null}
    </div>
  );
}

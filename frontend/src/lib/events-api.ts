import type { EventCard } from "@/components/mosque/event-board";
import { getJiloulEvent } from "@/lib/jiloul-events";
import { toPublicMediaUrl } from "@/lib/media";
import { serverApiFetch } from "@/lib/server-api";

type ApiEvent = {
  id: string;
  title?: Record<string, string> | string;
  title_localized?: string;
  description?: Record<string, string> | string;
  description_localized?: string;
  description_html?: string;
  type?: string;
  start_at?: string | null;
  location?: string | null;
  image_url?: string | null;
  gallery_urls?: string[] | null;
  youtube_url?: string | null;
  is_finished?: boolean;
  can_register?: boolean;
  requires_registration?: boolean;
  is_featured?: boolean;
  sort_order?: number;
  status?: string;
};

function pickLocalized(
  value: Record<string, string> | string | undefined,
  locale: string,
  fallback = "",
): string {
  if (!value) return fallback;
  if (typeof value === "string") return value.trim() || fallback;
  const order =
    locale === "en" ? ["en", "fr", "ar"] : locale === "ar" ? ["ar", "fr", "en"] : ["fr", "en", "ar"];
  for (const key of order) {
    const text = (value[key] || "").trim();
    if (text) return text;
  }
  const first = Object.values(value).map((item) => item.trim()).find(Boolean);
  return first || fallback;
}

function stripHtml(html: string): string {
  return html.replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
}

export function mapApiEvent(raw: ApiEvent, locale: string): EventCard {
  // Toujours privilégier la locale de l’URL (fr/en/ar), pas title_localized
  // qui suit Accept-Language du navigateur (souvent l’anglais).
  const titleFromI18n = pickLocalized(
    typeof raw.title === "object" ? raw.title : undefined,
    locale,
  );
  const title =
    titleFromI18n ||
    (typeof raw.title === "string" ? raw.title.trim() : "") ||
    raw.title_localized?.trim() ||
    "Événement";
  const htmlFromI18n = pickLocalized(
    typeof raw.description === "object" ? raw.description : undefined,
    locale,
  );
  const html = htmlFromI18n || raw.description_html?.trim() || "";
  const description =
    stripHtml(html) ||
    raw.description_localized?.trim() ||
    "";

  const finished =
    raw.is_finished === true ||
    raw.status === "completed" ||
    (!!raw.start_at && new Date(raw.start_at).getTime() < Date.now() && raw.status !== "ongoing");

  return {
    id: raw.id,
    title,
    description,
    body: html || description,
    type: raw.type || "other",
    startAt: raw.start_at || "",
    location: raw.location || "",
    image: toPublicMediaUrl(raw.image_url, "/brand/slide-centre.jpg"),
    isFinished: finished,
    canRegister: raw.can_register === true,
    youtubeUrl: raw.youtube_url || "",
    gallery: (() => {
      const fromApi = Array.isArray(raw.gallery_urls)
        ? raw.gallery_urls.map((url) => toPublicMediaUrl(url)).filter(Boolean)
        : [];
      if (fromApi.length > 0) return fromApi;
      const cover = toPublicMediaUrl(raw.image_url);
      return cover ? [cover] : undefined;
    })(),
    featured: raw.is_featured === true,
    sortOrder: typeof raw.sort_order === "number" ? raw.sort_order : Number(raw.sort_order) || 0,
  };
}

function slideRank(order?: number): number {
  const n = order ?? 0;
  return n > 0 ? n : Number.MAX_SAFE_INTEGER;
}

function sortEvents(events: EventCard[]): EventCard[] {
  return [...events].sort((a, b) => {
    if (!!a.featured !== !!b.featured) return a.featured ? -1 : 1;
    const rankDiff = slideRank(a.sortOrder) - slideRank(b.sortOrder);
    if (rankDiff !== 0) return rankDiff;
    if (a.isFinished !== b.isFinished) return a.isFinished ? 1 : -1;
    return (a.startAt || "").localeCompare(b.startAt || "");
  });
}

/** Uniquement les événements du back-office (API). */
export async function loadEvents(locale: string): Promise<EventCard[]> {
  const body = await serverApiFetch<{ data?: ApiEvent[] }>("/mosque/events", {
    timeoutMs: 8000,
    revalidate: false,
    locale,
  });

  if (!Array.isArray(body?.data)) {
    return [];
  }

  return sortEvents(body.data.map((item) => mapApiEvent(item, locale)));
}

function clientApiBase(): string {
  // Même origine via rewrite Next → Laravel (évite prod / CORS).
  if (typeof window !== "undefined") {
    return "/api/v1";
  }
  return (process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000/api/v1").replace(/\/$/, "");
}

/**
 * Fetch navigateur (évite le cache SSR / URL de prod).
 * `null` = échec réseau ; `[]` = BO sans événements.
 */
export async function fetchEventsClient(locale: string): Promise<EventCard[] | null> {
  try {
    const response = await fetch(`${clientApiBase()}/mosque/events`, {
      headers: {
        Accept: "application/json",
        "Accept-Language": locale,
        "X-Locale": locale,
      },
      cache: "no-store",
    });
    if (!response.ok) return null;
    const body = (await response.json()) as { data?: ApiEvent[] };
    if (!Array.isArray(body?.data)) return null;
    return sortEvents(body.data.map((item) => mapApiEvent(item, locale)));
  } catch {
    return null;
  }
}

export async function loadEvent(locale: string, id: string): Promise<EventCard | null> {
  const body = await serverApiFetch<{ data?: ApiEvent }>(`/mosque/events/${encodeURIComponent(id)}`, {
    timeoutMs: 8000,
    revalidate: false,
    locale,
  });

  if (body?.data) {
    return mapApiEvent(body.data, locale);
  }

  // Anciens liens /evenements/ansaroudine etc. (À propos)
  return getJiloulEvent(locale, id) ?? null;
}

export async function fetchEventClient(locale: string, id: string): Promise<EventCard | null> {
  try {
    const response = await fetch(`${clientApiBase()}/mosque/events/${encodeURIComponent(id)}`, {
      headers: {
        Accept: "application/json",
        "Accept-Language": locale,
        "X-Locale": locale,
      },
      cache: "no-store",
    });
    if (response.ok) {
      const body = (await response.json()) as { data?: ApiEvent };
      if (body?.data) return mapApiEvent(body.data, locale);
    }
  } catch {
    /* ignore */
  }
  return getJiloulEvent(locale, id) ?? null;
}

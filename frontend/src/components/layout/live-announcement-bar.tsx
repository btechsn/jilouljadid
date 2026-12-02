"use client";

import { useLocale, useTranslations } from "next-intl";

import { CommuniqueBar } from "@/components/layout/communique-bar";
import { useAnnouncements } from "@/hooks/useAnnouncements";

/** Force le préfixe de langue pour les liens internes (évite /evenements → /en/…). */
function localizeHref(href: string | null | undefined, locale: string, fallback: string): string {
  if (!href?.trim()) return fallback;
  const raw = href.trim();
  if (/^https?:\/\//i.test(raw) || raw.startsWith("#") || raw.startsWith("mailto:") || raw.startsWith("tel:")) {
    return raw;
  }
  if (/^\/(fr|en|ar)(\/|$)/.test(raw)) return raw;
  const path = raw.startsWith("/") ? raw : `/${raw}`;
  return `/${locale}${path}`;
}

export function LiveAnnouncementBar() {
  const locale = useLocale();
  const t = useTranslations("announcements");
  const { announcements } = useAnnouncements(locale);
  const eventsHref = `/${locale}/evenements`;

  const items = announcements
    .map((item) => {
      const text = item.message || item.title;
      if (!text) return null;
      return {
        id: item.id,
        text,
        href: localizeHref(item.action_url, locale, eventsHref),
      };
    })
    .filter((item): item is { id: string; text: string; href: string } => item !== null);

  return (
    <CommuniqueBar
      items={items}
      label={t("communique")}
      listHref={eventsHref}
    />
  );
}

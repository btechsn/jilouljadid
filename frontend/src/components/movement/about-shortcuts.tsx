"use client";

import Link from "next/link";
import { useEffect, useRef, useState, type ReactNode } from "react";

type Locale = "fr" | "en" | "ar";

type Figure = {
  value: number | null;
  label: string;
};

type Shortcut = {
  href: string;
  label: string;
  tone: string;
  icon: "network" | "aims" | "events" | "community";
  figures: Figure[];
};

type PublicStats = {
  dahiras: number;
  lives: number;
  events: number;
  members: number;
  aims: number;
  organizations: number;
};

const FALLBACK_STATS: PublicStats = {
  dahiras: 0,
  lives: 0,
  events: 0,
  members: 0,
  aims: 4,
  organizations: 0,
};

const COPY: Record<
  Locale,
  {
    aria: string;
    dahirasLabel: string;
    dahirasTitle: string;
    aimsLabel: string;
    aimsTitle: string;
    eventsLabel: string;
    eventsTitle: string;
    membersLabel: string;
    membersTitle: string;
  }
> = {
  fr: {
    aria: "Raccourcis du mouvement",
    dahirasLabel: "Sections",
    dahirasTitle: "Le réseau",
    aimsLabel: "Priorités",
    aimsTitle: "Objectifs",
    eventsLabel: "Moments",
    eventsTitle: "Événements",
    membersLabel: "Membres",
    membersTitle: "Communauté",
  },
  en: {
    aria: "Movement shortcuts",
    dahirasLabel: "Sections",
    dahirasTitle: "The network",
    aimsLabel: "Priorities",
    aimsTitle: "Aims",
    eventsLabel: "Moments",
    eventsTitle: "Events",
    membersLabel: "Members",
    membersTitle: "Community",
  },
  ar: {
    aria: "اختصارات الحركة",
    dahirasLabel: "أقسام",
    dahirasTitle: "الشبكة",
    aimsLabel: "أولويات",
    aimsTitle: "الأهداف",
    eventsLabel: "محطات",
    eventsTitle: "الفعاليات",
    membersLabel: "أعضاء",
    membersTitle: "المجتمع",
  },
};

const TONES = ["bg-brand-800", "bg-primary", "bg-brand-900", "bg-brand-700"] as const;

function hrefOf(locale: string, href: string) {
  if (href.startsWith("#")) return href;
  return `/${locale}${href}`;
}

function useCountUp(target: number, active: boolean, duration = 1100) {
  const [value, setValue] = useState(0);

  useEffect(() => {
    if (!active) {
      setValue(0);
      return;
    }
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      setValue(target);
      return;
    }
    let frame = 0;
    const start = performance.now();
    const tick = (now: number) => {
      const progress = Math.min(1, (now - start) / duration);
      const eased = 1 - Math.pow(1 - progress, 3);
      setValue(Math.round(target * eased));
      if (progress < 1) frame = requestAnimationFrame(tick);
    };
    frame = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(frame);
  }, [active, target, duration]);

  return value;
}

function FigureValue({ target, active }: { target: number | null; active: boolean }) {
  const counted = useCountUp(target ?? 0, active && target !== null);
  if (target === null) return <>–</>;
  return <>{counted}</>;
}

async function fetchPublicStats(): Promise<PublicStats> {
  const base = process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000/api/v1";
  try {
    const response = await fetch(`${base}/stats/public`, {
      headers: { Accept: "application/json" },
      next: undefined,
      cache: "no-store",
    } as RequestInit);
    if (!response.ok) return FALLBACK_STATS;
    const body = await response.json();
    const data = body?.data ?? body;
    return {
      dahiras: Number(data?.dahiras ?? 0),
      lives: Number(data?.lives ?? 0),
      events: Number(data?.events ?? 0),
      members: Number(data?.members ?? 0),
      aims: Number(data?.aims ?? 4),
      organizations: Number(data?.organizations ?? 0),
    };
  } catch {
    return FALLBACK_STATS;
  }
}

export function AboutShortcuts({ locale }: { locale: string }) {
  const lang: Locale = locale === "en" || locale === "ar" ? locale : "fr";
  const copy = COPY[lang];
  const arabic = lang === "ar";
  const ref = useRef<HTMLElement>(null);
  const [visible, setVisible] = useState(false);
  const [settled, setSettled] = useState(false);
  const [stats, setStats] = useState<PublicStats>(FALLBACK_STATS);

  useEffect(() => {
    let cancelled = false;
    fetchPublicStats().then((next) => {
      if (!cancelled) setStats(next);
    });
    return () => {
      cancelled = true;
    };
  }, []);

  useEffect(() => {
    const node = ref.current;
    if (!node) return;
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      setVisible(true);
      setSettled(true);
      return;
    }
    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry?.isIntersecting) {
          setVisible(true);
          observer.disconnect();
        }
      },
      { threshold: 0.25 },
    );
    observer.observe(node);
    return () => observer.disconnect();
  }, []);

  useEffect(() => {
    if (!visible) return;
    const timer = window.setTimeout(() => setSettled(true), 900);
    return () => window.clearTimeout(timer);
  }, [visible]);

  const shortcuts: Array<{
    href: string;
    label: string;
    icon: Shortcut["icon"];
    figures: Figure[];
  }> = [
    {
      href: "/communaute",
      label: copy.dahirasTitle,
      icon: "network",
      figures: [{ value: stats.dahiras, label: copy.dahirasLabel }],
    },
    {
      href: "#objectifs",
      label: copy.aimsTitle,
      icon: "aims",
      figures: [{ value: stats.aims, label: copy.aimsLabel }],
    },
    {
      href: "/evenements",
      label: copy.eventsTitle,
      icon: "events",
      figures: [{ value: stats.events, label: copy.eventsLabel }],
    },
    {
      href: "/communaute",
      label: copy.membersTitle,
      icon: "community",
      figures: [{ value: stats.members, label: copy.membersLabel }],
    },
  ];

  return (
    <nav
      ref={ref}
      aria-label={copy.aria}
      className="nh-container relative z-10 -mt-10 grid grid-cols-2 gap-2 sm:-mt-12 sm:gap-3 lg:grid-cols-4"
    >
      {shortcuts.map((item, index) => (
        <Link
          key={item.href}
          href={hrefOf(locale, item.href)}
          style={{ transitionDelay: settled ? "0ms" : visible ? `${index * 90}ms` : "0ms" }}
          className={`nh-shortcut-card ${visible ? "nh-shortcut-card--visible" : ""}`}
        >
          <span
            className={`${TONES[index]} nh-shortcut-card__inner flex min-h-32 flex-col items-center justify-center gap-1.5 px-2 py-4 text-center text-white sm:min-h-36 sm:gap-2 sm:px-4 sm:py-5`}
          >
            <ShortcutIcon name={item.icon} />
            <span className="flex max-w-full flex-wrap items-end justify-center gap-x-3 gap-y-1">
              {item.figures.map((figure) => (
                <span key={figure.label} className="flex min-w-0 flex-col items-center">
                  <span className="nh-numeric text-xl font-extrabold leading-none text-white sm:text-2xl">
                    <FigureValue target={figure.value} active={visible} />
                  </span>
                  <span
                    className={`mt-1 max-w-full text-[0.65rem] leading-tight text-white/80 sm:text-xs ${arabic ? "font-arabic" : ""}`}
                  >
                    {figure.label}
                  </span>
                </span>
              ))}
            </span>
            <span
              className={`max-w-full text-xs font-semibold leading-tight sm:text-small ${arabic ? "font-arabic" : ""}`}
            >
              {item.label}
            </span>
          </span>
        </Link>
      ))}
    </nav>
  );
}

function ShortcutIcon({ name }: { name: Shortcut["icon"] }) {
  const common = "size-7 text-gold-300";
  const icons: Record<Shortcut["icon"], ReactNode> = {
    /* Sections / réseau : nœuds reliés */
    network: (
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true" className={common}>
        <circle cx="7" cy="7" r="2.25" />
        <circle cx="17" cy="7" r="2.25" />
        <circle cx="12" cy="17" r="2.25" />
        <path d="M8.8 8.4 10.8 15.2M15.2 8.4 13.2 15.2M9.3 7h5.4" strokeLinecap="round" />
      </svg>
    ),
    /* Objectifs : cible */
    aims: (
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true" className={common}>
        <circle cx="12" cy="12" r="8" />
        <circle cx="12" cy="12" r="4.5" />
        <circle cx="12" cy="12" r="1.4" fill="currentColor" stroke="none" />
        <path d="M12 2.8v2.4M12 18.8v2.4M2.8 12h2.4M18.8 12h2.4" strokeLinecap="round" />
      </svg>
    ),
    /* Événements : calendrier */
    events: (
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true" className={common}>
        <rect x="3.5" y="5" width="17" height="15" rx="2" />
        <path d="M8 3.2v3.2M16 3.2v3.2M3.5 10h17" strokeLinecap="round" />
        <path d="M8 14h.01M12 14h.01M16 14h.01M8 17.5h.01M12 17.5h.01" strokeLinecap="round" />
      </svg>
    ),
    /* Communauté : personnes */
    community: (
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true" className={common}>
        <circle cx="9" cy="8" r="2.5" />
        <circle cx="16.2" cy="9" r="2" />
        <path d="M4.2 18c.9-2.6 2.7-3.9 4.8-3.9s3.9 1.3 4.8 3.9" strokeLinecap="round" />
        <path d="M13.4 15.1c1.1-.7 2.4-1.1 3.9-1.1 1.7 0 3.1.6 4 2.4" strokeLinecap="round" />
      </svg>
    ),
  };
  return icons[name];
}

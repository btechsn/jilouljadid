"use client";

import { useTranslations } from "next-intl";

import { cn } from "@/lib/utils";

/** Appel à commander sa carte de membre (page Communauté). */
export function MembershipCardCta({ locale, className }: { locale: string; className?: string }) {
  const t = useTranslations("cardOrder");

  return (
    <a
      href={`/${locale}/carte-membre`}
      className={cn(
        "nh-card-cta group flex flex-col items-start gap-4 rounded-2xl border border-gold-200 bg-gold-50 p-5 text-brand-950 transition hover:border-gold-300 hover:shadow-sm",
        className,
      )}
    >
      <span className="font-sans text-lg font-extrabold leading-snug">{t("ctaTitle")}</span>
      <span className="nh-card-cta-button inline-flex h-10 w-full items-center justify-center gap-2 rounded-full bg-brand-900 px-5 text-xs font-semibold uppercase tracking-wide text-white transition group-hover:bg-brand-800">
        {t("ctaButtonShort")}
        <span aria-hidden className="nh-card-cta-arrow inline-block">→</span>
      </span>
    </a>
  );
}

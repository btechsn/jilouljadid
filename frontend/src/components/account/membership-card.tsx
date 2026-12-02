"use client";

import { useEffect, useState } from "react";
import { useLocale, useTranslations } from "next-intl";

import type { User } from "@/hooks/useAuth";
import { type CardOnlineMethod, MembershipCardPayNow } from "@/components/account/membership-card-pay-now";
import { api } from "@/lib/api";
import { fetchApiJson } from "@/lib/api-fetch";
import { cardCountryLabel, cardFlagUrl } from "@/lib/card-countries";
import { cn } from "@/lib/utils";

type Props = {
  user: User;
};

function formatDate(value: string | null | undefined): string {
  if (!value) return "—";
  const date = new Date(value.includes("T") ? value : `${value}T12:00:00`);
  if (Number.isNaN(date.getTime())) return value;
  const d = String(date.getDate()).padStart(2, "0");
  const m = String(date.getMonth() + 1).padStart(2, "0");
  const y = date.getFullYear();
  return `${d}/${m}/${y}`;
}

function photoUrl(user: User): string | null {
  if (user.avatar_url && !user.avatar_url.startsWith("data:")) return user.avatar_url;
  if (user.avatar) {
    if (user.avatar.startsWith("http") || user.avatar.startsWith("/")) return user.avatar;
    return `/storage/${user.avatar}`;
  }
  return null;
}

/** Affichage téléphone type carte (ex. 77 620 20 20). */
function formatCardPhone(phone: string | null | undefined): string {
  if (!phone) return "—";
  const digits = phone.replace(/\D/g, "");
  let local = digits;
  if (digits.startsWith("221") && digits.length >= 12) local = digits.slice(3);
  if (local.length === 9) {
    return `${local.slice(0, 2)} ${local.slice(2, 5)} ${local.slice(5, 7)} ${local.slice(7, 9)}`;
  }
  if (digits.length > 9) {
    return `+${digits.slice(0, digits.length - 9)} ${digits.slice(-9, -7)} ${digits.slice(-7, -4)} ${digits.slice(-4, -2)} ${digits.slice(-2)}`;
  }
  return phone;
}

/**
 * Carte JJ fidèle aux templates fournis (recto-blank + verso-alt) :
 * fond image + photo / valeurs positionnées dessus.
 */
export function MembershipCardPanel({ user }: Props) {
  const locale = useLocale();
  const t = useTranslations("auth");
  const enabled = !!user.membership_card_enabled;
  const photo = photoUrl(user);
  const fullName = user.full_name || `${user.first_name} ${user.last_name}`.trim();
  const number = user.membership_number || "—";
  const phone = formatCardPhone(user.phone);
  const fonction = user.card_fonction || "—";
  const place = user.birth_place || "—";
  const joined = formatDate(user.card_joined_at || user.created_at);
  const countryCode = (user.card_country || "SN").toUpperCase();
  const countryLabel = cardCountryLabel(countryCode);
  const flagUrl = cardFlagUrl(countryCode);
  const isSenegal = countryCode === "SN";
  const [cardPrice, setCardPrice] = useState<number | null>(null);
  const [pendingManual, setPendingManual] = useState(false);
  const [onlineMethods, setOnlineMethods] = useState<CardOnlineMethod[]>([]);

  useEffect(() => {
    if (enabled) return;
    let alive = true;
    void (async () => {
      const offer = (await fetchApiJson("/membership-card/offer")) as {
        data?: { available?: boolean; price_minor?: number; online_methods?: CardOnlineMethod[] };
      } | null;
      if (alive && offer?.data?.available) {
        setCardPrice(offer.data.price_minor ?? 0);
        setOnlineMethods(offer.data.online_methods ?? []);
      }
      try {
        const current = (await api.get("/membership-card/order")) as unknown as {
          data?: { order?: { status?: string; manual?: boolean; method?: string } | null };
        };
        const order = current.data?.order;
        if (alive) setPendingManual(order?.status === "pending_payment" && (order.manual ?? order.method === "cash"));
      } catch {
        // Pas de commande en cours.
      }
    })();
    return () => {
      alive = false;
    };
  }, [enabled]);

  // Positions calibrées sur recto-blank.jpg — texte juste au-dessus du trait (pas barré)
  const fields = [
    { top: "41.6%", left: "52.7%", maxWidth: "41.8%", value: fullName },
    { top: "48.5%", left: "39.0%", maxWidth: "55.5%", value: place },
    { top: "55.3%", left: "51.4%", maxWidth: "43.1%", value: number },
    { top: "62.2%", left: "44.2%", maxWidth: "50.3%", value: fonction },
    { top: "68.9%", left: "52.7%", maxWidth: "41.8%", value: joined },
  ];

  useEffect(() => {
    const style = document.createElement("style");
    style.setAttribute("data-membership-card-print", "1");
    // visibility:hidden laisse la hauteur du reste de la page → page blanche.
    // On écrase le flux hors carte, et on force exactement 2 pages A4 paysage.
    style.textContent = `
      @media print {
        @page {
          size: A4 landscape;
          margin: 0;
        }
        html, body {
          margin: 0 !important;
          padding: 0 !important;
          width: auto !important;
          height: 0 !important;
          overflow: hidden !important;
          background: #fff !important;
          -webkit-print-color-adjust: exact !important;
          print-color-adjust: exact !important;
        }
        body * {
          visibility: hidden !important;
          box-shadow: none !important;
        }
        /* Empêche le reste du dashboard (invisible) de générer une 3ᵉ page */
        body.printing-membership-card *:not(.membership-card-print):not(.membership-card-print *) {
          height: 0 !important;
          max-height: 0 !important;
          min-height: 0 !important;
          overflow: hidden !important;
          margin: 0 !important;
          padding: 0 !important;
          border: 0 !important;
        }
        .membership-card-print,
        .membership-card-print * {
          visibility: visible !important;
        }
        .membership-card-print {
          position: absolute !important;
          left: 0 !important;
          top: 0 !important;
          right: auto !important;
          bottom: auto !important;
          margin: 0 !important;
          padding: 0 !important;
          max-width: none !important;
          width: 297mm !important;
          height: auto !important;
          max-height: none !important;
          display: block !important;
          gap: 0 !important;
          background: #fff !important;
          overflow: visible !important;
        }
        .membership-card-print .membership-card-face {
          position: relative !important;
          box-sizing: border-box !important;
          width: 297mm !important;
          height: 210mm !important;
          max-width: none !important;
          max-height: 210mm !important;
          min-height: 210mm !important;
          margin: 0 !important;
          padding: 0 !important;
          overflow: hidden !important;
          border-radius: 0 !important;
          box-shadow: none !important;
          outline: none !important;
          aspect-ratio: auto !important;
          break-inside: avoid !important;
          page-break-inside: avoid !important;
        }
        .membership-card-recto {
          break-after: page !important;
          page-break-after: always !important;
        }
        .membership-card-verso {
          break-after: avoid !important;
          page-break-after: avoid !important;
          break-before: avoid !important;
          page-break-before: avoid !important;
        }
        .membership-card-face > img:first-child {
          object-fit: fill !important;
        }
        /* Les rem/vw restent minuscules sur A4 : taille absolue liée à la page */
        .membership-card-print .membership-card-field {
          font-size: 6.1mm !important;
          font-weight: 700 !important;
          letter-spacing: 0.01em !important;
          line-height: 1 !important;
        }
        .membership-card-print .membership-card-phone span {
          font-size: 7.2mm !important;
        }
        .membership-card-print .membership-card-phone svg {
          width: 6.5mm !important;
          height: 6.5mm !important;
        }
        .print\\\\:hidden { display: none !important; }
      }
    `;
    document.head.appendChild(style);

    const beforePrint = () => {
      document.body.classList.add("printing-membership-card");
    };
    const afterPrint = () => {
      document.body.classList.remove("printing-membership-card");
    };
    window.addEventListener("beforeprint", beforePrint);
    window.addEventListener("afterprint", afterPrint);

    return () => {
      style.remove();
      window.removeEventListener("beforeprint", beforePrint);
      window.removeEventListener("afterprint", afterPrint);
      document.body.classList.remove("printing-membership-card");
    };
  }, []);

  return (
    <div className="space-y-5">
      <div className="rounded-3xl bg-white p-5 shadow-xl shadow-brand-950/5 ring-1 ring-black/5 sm:p-6 print:hidden">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="font-sans text-lg font-extrabold text-content">{t("cardTitle")}</p>
            {!enabled ? (
              <p className="mt-1 text-sm text-content-secondary">{t("cardLocked")}</p>
            ) : null}
          </div>
          <button
            type="button"
            disabled={!enabled}
            onClick={() => enabled && window.print()}
            className={cn(
              "rounded-full px-4 py-2 text-sm font-semibold transition",
              enabled
                ? "bg-brand-800 text-white hover:bg-brand-700"
                : "cursor-not-allowed bg-neutral-200 text-neutral-500",
            )}
          >
            {t("cardPrint")}
          </button>
        </div>
        {!enabled ? (
          <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-950 ring-1 ring-amber-200/80">
            <p className="min-w-0 flex-1">{pendingManual ? t("cardPayPending") : t("cardLockedHint")}</p>
            {cardPrice !== null ? (
              <a
                href={`/${locale}/carte-membre`}
                className="inline-flex h-10 shrink-0 items-center justify-center rounded-full bg-brand-900 px-5 text-xs font-semibold uppercase tracking-wide text-white transition hover:bg-brand-800"
              >
                {pendingManual
                  ? t("cardPayPendingCta")
                  : t("cardPayCta", {
                      amount: new Intl.NumberFormat(locale, { style: "currency", currency: "XOF", maximumFractionDigits: 0 }).format(cardPrice),
                    })}
              </a>
            ) : null}
            {pendingManual ? <MembershipCardPayNow methods={onlineMethods} className="w-full border-t border-amber-200/80 pt-3" /> : null}
          </div>
        ) : null}
      </div>

      <div
        className={cn(
          "membership-card-print mx-auto grid w-full max-w-[52rem] gap-6",
          !enabled && "pointer-events-none select-none opacity-55",
        )}
        lang={locale}
      >
        {/* RECTO — page 1 à l’impression (activer recto-verso sur l’imprimante) */}
        <div
          className="membership-card-face membership-card-recto relative aspect-[1024/682] w-full overflow-hidden rounded-[1.25rem] shadow-xl ring-1 ring-black/10"
          style={{ containerType: "size" }}
        >
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src="/brand/membership-card/recto-blank.jpg?v=3"
            alt=""
            className="absolute inset-0 size-full object-fill"
            draggable={false}
          />

          {/* Photo dans le cadre doré du template (slot blanc mesuré) */}
          <div
            className="absolute overflow-hidden bg-[#fcfcfe]"
            style={{
              left: "5.96%",
              top: "42.38%",
              width: "19.24%",
              height: "33.87%",
              borderRadius: "16%",
            }}
          >
            {photo ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={photo} alt="" className="size-full object-cover object-[center_20%]" draggable={false} />
            ) : null}
          </div>

          {/* Valeurs uniquement — libellés déjà dessinés sur le template */}
          {fields.map((field) => (
            <p
              key={field.top}
              className="membership-card-field absolute m-0 truncate font-sans font-bold leading-none text-[#0b1530]"
              style={{
                top: field.top,
                left: field.left,
                maxWidth: field.maxWidth,
                fontSize: "2.05cqw",
              }}
            >
              {field.value}
            </p>
          ))}
        </div>

        {/* VERSO — template d’origine + téléphone membre sous le bandeau pays */}
        <div
          className="membership-card-face membership-card-verso relative aspect-[881/676] w-full overflow-hidden rounded-[1.25rem] shadow-xl ring-1 ring-black/10"
          style={{ containerType: "size" }}
        >
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={isSenegal ? "/brand/membership-card/verso-blank.jpg" : "/brand/membership-card/verso-neutral.jpg"}
            alt=""
            className="absolute inset-0 size-full object-fill"
            draggable={false}
          />

          {!isSenegal ? (
            <>
              {/* Même rendu que le drapeau sénégalais du template : pleine largeur, très estompé */}
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src={flagUrl}
                alt=""
                className="pointer-events-none absolute object-cover mix-blend-multiply"
                style={{
                  left: "1%",
                  width: "98%",
                  top: "27.5%",
                  height: "39%",
                  opacity: 0.24,
                  WebkitMaskImage:
                    "linear-gradient(to bottom, transparent 0%, #000 14%, #000 90%, transparent 100%), linear-gradient(to right, transparent 0%, #000 4%, #000 96%, transparent 100%)",
                  WebkitMaskComposite: "source-in",
                  maskImage:
                    "linear-gradient(to bottom, transparent 0%, #000 14%, #000 90%, transparent 100%), linear-gradient(to right, transparent 0%, #000 4%, #000 96%, transparent 100%)",
                  maskComposite: "intersect",
                }}
                draggable={false}
              />
              {/* Nom du pays dans le bandeau bleu du template */}
              <span
                className="membership-card-country absolute z-[2] -translate-x-1/2 -translate-y-1/2 whitespace-nowrap text-center font-sans font-extrabold leading-none text-white"
                style={{
                  left: "49.55%",
                  top: "71%",
                  maxWidth: "70%",
                  fontSize: `${Math.min(3.9, 66 / (countryLabel.length * 0.56))}cqw`,
                }}
              >
                {countryLabel}
              </span>
            </>
          ) : null}

          {/* Icône + téléphone : sous le bandeau pays, au-dessus du footer */}
          <div
            className="membership-card-phone absolute left-1/2 z-[3] flex -translate-x-1/2 items-center gap-[0.85cqw] text-[#0b2a55]"
            style={{ top: "76.8%" }}
          >
            <svg
              viewBox="0 0 24 24"
              aria-hidden
              className="shrink-0"
              style={{ width: "3.6cqw", height: "3.6cqw" }}
              fill="currentColor"
            >
              <path d="M6.6 10.8c1.4 2.8 3.8 5.1 6.6 6.6l2.2-2.2c.3-.3.7-.4 1.1-.2 1.2.4 2.5.6 3.8.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1C10.6 21 3 13.4 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.6.6 3.8.1.4 0 .8-.3 1.1L6.6 10.8z" />
            </svg>
            <span
              className="m-0 font-sans font-extrabold tracking-wide"
              style={{ fontSize: "3.5cqw", lineHeight: 1 }}
            >
              {phone}
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}

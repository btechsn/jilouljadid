"use client";

import Image from "next/image";
import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";

import { api } from "@/lib/api";
import { cn } from "@/lib/utils";

export type CardOnlineMethod = "wave" | "orange_money" | "stripe" | "paypal";

const ICONS: Record<CardOnlineMethod, string> = {
  wave: "/brand/payments/wave.png",
  orange_money: "/brand/payments/orange-money.png",
  stripe: "/brand/payments/stripe.png",
  paypal: "/brand/payments/paypal.png",
};

/** Paiement en ligne d’une demande de carte déjà enregistrée (ex. « payer au bureau »). */
export function MembershipCardPayNow({ methods, className }: { methods: CardOnlineMethod[]; className?: string }) {
  const locale = useLocale();
  const t = useTranslations("cardOrder");
  const [busy, setBusy] = useState<CardOnlineMethod | null>(null);
  const [error, setError] = useState("");

  if (methods.length === 0) return null;

  const pay = async (method: CardOnlineMethod) => {
    setBusy(method);
    setError("");
    try {
      const response = (await api.post("/membership-card/order/pay", { method, locale })) as unknown as {
        checkout_url?: string;
      };
      if (response.checkout_url) {
        window.location.assign(response.checkout_url);
        return;
      }
      setError(t("error"));
    } catch (err: unknown) {
      const data = (err as { data?: { message?: string } })?.data;
      setError(data?.message || (err instanceof Error ? err.message : t("error")));
    }
    setBusy(null);
  };

  return (
    <div className={className}>
      <p className="text-sm font-semibold text-content">{t("payNowTitle")}</p>
      <div className="mt-2 flex flex-wrap gap-3">
        {methods.map((method) => (
          <button
            key={method}
            type="button"
            onClick={() => void pay(method)}
            disabled={busy !== null}
            title={t(`methods.${method}`)}
            aria-label={t(`methods.${method}`)}
            className={cn(
              "flex h-14 w-24 items-center justify-center rounded-2xl bg-white p-2 ring-2 ring-black/5 transition hover:ring-brand-300 disabled:opacity-60",
              busy === method && "animate-pulse ring-brand-800",
            )}
          >
            <Image src={ICONS[method]} alt="" width={64} height={40} className="max-h-full w-auto object-contain" />
          </button>
        ))}
      </div>
      {error ? <p className="mt-2 text-sm text-red-700">{error}</p> : null}
    </div>
  );
}

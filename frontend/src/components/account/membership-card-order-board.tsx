"use client";

import Image from "next/image";
import { ChangeEvent, FormEvent, useCallback, useEffect, useRef, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { useSearchParams } from "next/navigation";

import { MembershipCardPayNow } from "@/components/account/membership-card-pay-now";
import { PageHeading } from "@/components/layout/page-heading";
import { useAuth } from "@/hooks/useAuth";
import { Link } from "@/i18n/routing";
import { api } from "@/lib/api";
import { fetchApiJson } from "@/lib/api-fetch";
import { CARD_COUNTRIES } from "@/lib/card-countries";
import { paypalEuros } from "@/lib/paypal";
import { cn } from "@/lib/utils";

const FIELD =
  "h-11 w-full rounded-xl border border-black/10 bg-[#f8f9fa] px-3 text-sm text-content outline-none transition placeholder:text-content-secondary/70 focus:border-brand-500 focus:bg-white focus:ring-2 focus:ring-gold-300/50 disabled:opacity-70";

type OnlineMethod = "wave" | "orange_money" | "stripe" | "paypal";
type TransferProvider = "wave" | "orange_money";
type Method = OnlineMethod | `transfer_${TransferProvider}` | "manual";

type Offer = {
  price_minor: number;
  currency: string;
  available: boolean;
  online_methods: OnlineMethod[];
  manual: { wave_phone: string | null; orange_money_phone: string | null };
};

type Order = {
  id: string;
  status: "pending_payment" | "paid" | "printed" | "cancelled";
  method: string;
  manual?: boolean;
  amount_minor: number;
};

type CurrentState = {
  card_enabled: boolean;
  membership_number: string | null;
  order: Order | null;
};

const METHOD_ICONS: Record<OnlineMethod, string> = {
  wave: "/brand/payments/wave.png",
  orange_money: "/brand/payments/orange-money.png",
  stripe: "/brand/payments/stripe.png",
  paypal: "/brand/payments/paypal.png",
};

function money(amount: number, locale: string): string {
  return new Intl.NumberFormat(locale, { style: "currency", currency: "XOF", maximumFractionDigits: 0 }).format(amount);
}

function transferOptions(offer: Offer): { provider: TransferProvider; phone: string }[] {
  const phones: Record<TransferProvider, string | null> = {
    wave: offer.manual.wave_phone,
    orange_money: offer.manual.orange_money_phone,
  };
  return (Object.keys(phones) as TransferProvider[])
    .filter((provider) => phones[provider] && !offer.online_methods.includes(provider))
    .map((provider) => ({ provider, phone: phones[provider] as string }));
}

function transferProvider(method: string): TransferProvider | null {
  return method === "transfer_wave" ? "wave" : method === "transfer_orange_money" ? "orange_money" : null;
}

export function MembershipCardOrderBoard() {
  const locale = useLocale();
  const t = useTranslations("cardOrder");
  const searchParams = useSearchParams();
  const { user, loading, refresh, updateAvatar } = useAuth();

  const [offer, setOffer] = useState<Offer | null>(null);
  const [current, setCurrent] = useState<CurrentState | null>(null);
  const [firstName, setFirstName] = useState("");
  const [lastName, setLastName] = useState("");
  const [phone, setPhone] = useState("");
  const [birthDate, setBirthDate] = useState("");
  const [birthPlace, setBirthPlace] = useState("");
  const [country, setCountry] = useState("SN");
  const [fonction, setFonction] = useState("");
  const [method, setMethod] = useState<Method>("manual");
  const [busy, setBusy] = useState(false);
  const [photoBusy, setPhotoBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const fileRef = useRef<HTMLInputElement | null>(null);

  const returning = searchParams.get("paiement") === "retour";
  const cancelled = searchParams.get("paiement") === "annule";

  useEffect(() => {
    let alive = true;
    void (async () => {
      const body = await fetchApiJson("/membership-card/offer");
      if (!alive) return;
      const data = (body as { data?: Offer } | null)?.data ?? null;
      setOffer(data);
      if (data?.online_methods?.length) setMethod(data.online_methods[0]);
      else if (data) {
        const first = transferOptions(data)[0];
        if (first) setMethod(`transfer_${first.provider}`);
      }
    })();
    return () => {
      alive = false;
    };
  }, []);

  const loadCurrent = useCallback(async () => {
    try {
      const response = (await api.get("/membership-card/order")) as unknown as { data?: CurrentState };
      setCurrent(response.data ?? null);
      return response.data ?? null;
    } catch {
      return null;
    }
  }, []);

  useEffect(() => {
    if (!user) return;
    setFirstName(user.first_name || "");
    setLastName(user.last_name || "");
    setPhone(user.phone || "");
    setBirthDate(user.birth_date || "");
    setBirthPlace(user.birth_place || "");
    setCountry(user.card_country || "SN");
    setFonction(user.card_fonction || "");
    void loadCurrent();
  }, [user, loadCurrent]);

  // Retour de Wave / Orange Money / Stripe : on attend la confirmation du webhook.
  useEffect(() => {
    if (!user || !returning || current?.card_enabled) return;
    let tries = 0;
    const timer = window.setInterval(async () => {
      tries += 1;
      const state = await loadCurrent();
      if (state?.card_enabled || tries >= 30) {
        window.clearInterval(timer);
        if (state?.card_enabled) void refresh();
      }
    }, 4000);
    return () => window.clearInterval(timer);
  }, [user, returning, current?.card_enabled, loadCurrent, refresh]);

  const onPhoto = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    setPhotoBusy(true);
    setError("");
    try {
      await updateAvatar(file);
    } catch (err) {
      setError(err instanceof Error ? err.message : t("photoError"));
    } finally {
      setPhotoBusy(false);
    }
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const response = (await api.post("/membership-card/order", {
        first_name: firstName.trim() || null,
        last_name: lastName.trim() || null,
        phone: phone.trim() || null,
        birth_date: birthDate,
        birth_place: birthPlace.trim(),
        card_country: country,
        card_fonction: fonction.trim() || null,
        method,
        locale,
      })) as unknown as { checkout_url?: string; message?: string };

      if (response.checkout_url) {
        window.location.assign(response.checkout_url);
        return;
      }
      setNotice(response.message || t("manualSent"));
      await loadCurrent();
      void refresh();
    } catch (err: unknown) {
      const data = (err as { data?: { errors?: Record<string, string[]>; message?: string } })?.data;
      const fieldError = data?.errors ? Object.values(data.errors).flat()[0] : null;
      setError(fieldError || data?.message || (err instanceof Error ? err.message : t("error")));
    } finally {
      setBusy(false);
    }
  };

  const nextParam = `?next=${encodeURIComponent(`/${locale}/carte-membre`)}`;
  const price = offer?.price_minor ?? 0;
  const order = current?.order ?? null;
  const pendingManual = order?.status === "pending_payment" && (order.manual ?? order.method === "cash");
  const transfers = offer ? transferOptions(offer) : [];
  const selectedTransfer = transfers.find((item) => `transfer_${item.provider}` === method) ?? null;
  const pendingProvider = order ? (order.method === "wave" || order.method === "orange_money" ? order.method : null) : null;

  return (
    <article>
      <PageHeading eyebrow={t("eyebrow")} title={t("title")} lede={t("lede")} image="/brand/slide-centre.jpg" />

      <section className="bg-[#eef1f4] py-10 sm:py-14">
        <div className="nh-container">
          <div className="mx-auto max-w-2xl rounded-3xl bg-white p-6 shadow-xl shadow-brand-950/5 ring-1 ring-black/5 sm:p-8">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="font-sans text-2xl font-extrabold text-content">{t("formTitle")}</h2>
              {price > 0 ? (
                <span className="nh-numeric rounded-full bg-gold-100 px-4 py-1.5 text-sm font-bold text-brand-950">
                  {money(price, locale)}
                </span>
              ) : null}
            </div>
            <ol className="mt-4 grid gap-2 text-sm text-content-secondary sm:grid-cols-3">
              <li className="rounded-xl bg-[#f8f9fa] px-3 py-2"><strong className="text-content">1.</strong> {t("step1")}</li>
              <li className="rounded-xl bg-[#f8f9fa] px-3 py-2"><strong className="text-content">2.</strong> {t("step2")}</li>
              <li className="rounded-xl bg-[#f8f9fa] px-3 py-2"><strong className="text-content">3.</strong> {t("step3")}</li>
            </ol>

            {loading || offer === null ? (
              <div className="mt-6 h-40 animate-pulse rounded-2xl bg-[#f3f4f6]" />
            ) : !offer.available ? (
              <p className="mt-6 rounded-2xl bg-gold-100/60 p-5 text-sm text-brand-950">{t("unavailable")}</p>
            ) : !user ? (
              <div className="mt-6 rounded-2xl bg-brand-50 p-5 text-sm text-brand-950">
                <p>{t("needAccount")}</p>
                <div className="mt-4 flex flex-wrap gap-3">
                  <a
                    href={`/${locale}/compte/inscription${nextParam}`}
                    className="inline-flex h-11 items-center rounded-full bg-brand-900 px-5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800"
                  >
                    {t("createAccount")}
                  </a>
                  <a
                    href={`/${locale}/compte/connexion${nextParam}`}
                    className="inline-flex h-11 items-center rounded-full border border-brand-900/15 px-5 text-xs font-semibold uppercase tracking-wide text-brand-900 hover:bg-white"
                  >
                    {t("login")}
                  </a>
                </div>
              </div>
            ) : current?.card_enabled ? (
              <div className="mt-6 rounded-2xl bg-brand-50 p-5 text-sm text-brand-950">
                <p className="font-semibold">{t("cardReady")}</p>
                {current.membership_number ? (
                  <p className="mt-1 nh-numeric">{t("cardNumber", { number: current.membership_number })}</p>
                ) : null}
                <p className="mt-2">{t("cardPrintNote")}</p>
                <Link
                  href="/compte/tableau-de-bord"
                  className="mt-4 inline-flex h-11 items-center rounded-full bg-brand-900 px-5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800"
                >
                  {t("openDashboard")}
                </Link>
              </div>
            ) : returning ? (
              <div className="mt-6 flex items-center gap-3 rounded-2xl bg-brand-50 p-5 text-sm text-brand-950">
                <span className="size-5 shrink-0 animate-spin rounded-full border-2 border-brand-700 border-t-transparent" />
                <p>{t("waitingConfirmation")}</p>
              </div>
            ) : pendingManual && !notice ? (
              <ManualPending offer={offer} price={price} locale={locale} provider={pendingProvider} />
            ) : notice ? (
              <div className="mt-6 space-y-4">
                <p className="rounded-2xl bg-brand-50 p-5 text-sm font-semibold text-brand-950">{notice}</p>
                <ManualPending offer={offer} price={price} locale={locale} provider={pendingProvider} compact />
              </div>
            ) : (
              <form onSubmit={submit} className="mt-6 space-y-5">
                {cancelled ? (
                  <p className="rounded-xl bg-gold-100/70 px-4 py-3 text-sm text-brand-950">{t("paymentCancelled")}</p>
                ) : null}

                <div className="flex items-center gap-4">
                  <span className="relative size-20 shrink-0 overflow-hidden rounded-2xl bg-[#f3f4f6] ring-1 ring-black/5">
                    {user.avatar_url ? (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img src={user.avatar_url} alt="" className="size-full object-cover" />
                    ) : null}
                  </span>
                  <div>
                    <p className="text-sm font-semibold text-content">{t("photo")}</p>
                    <p className="text-xs text-content-secondary">{t("photoHint")}</p>
                    <button
                      type="button"
                      onClick={() => fileRef.current?.click()}
                      disabled={photoBusy}
                      className="mt-2 inline-flex h-9 items-center rounded-full border border-brand-900/15 px-4 text-xs font-semibold uppercase tracking-wide text-brand-900 hover:bg-brand-50 disabled:opacity-60"
                    >
                      {photoBusy ? t("loading") : user.avatar_url ? t("changePhoto") : t("addPhoto")}
                    </button>
                    <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={onPhoto} />
                  </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                  <Field label={t("firstName")}>
                    <input required value={firstName} disabled={!!user.first_name} onChange={(e) => setFirstName(e.target.value)} className={FIELD} />
                  </Field>
                  <Field label={t("lastName")}>
                    <input required value={lastName} disabled={!!user.last_name} onChange={(e) => setLastName(e.target.value)} className={FIELD} />
                  </Field>
                  <Field label={t("phone")}>
                    <input required type="tel" value={phone} disabled={!!user.phone} onChange={(e) => setPhone(e.target.value)} placeholder="+221 77 000 00 00" className={cn(FIELD, "nh-numeric")} dir="ltr" />
                  </Field>
                  <Field label={t("birthDate")}>
                    <input required type="date" value={birthDate} max={new Date().toISOString().slice(0, 10)} onChange={(e) => setBirthDate(e.target.value)} className={FIELD} />
                  </Field>
                  <Field label={t("birthPlace")}>
                    <input required value={birthPlace} onChange={(e) => setBirthPlace(e.target.value)} className={FIELD} />
                  </Field>
                  <Field label={t("country")}>
                    <select value={country} onChange={(e) => setCountry(e.target.value)} className={FIELD}>
                      {CARD_COUNTRIES.map((item) => (
                        <option key={item.code} value={item.code}>{item.label}</option>
                      ))}
                    </select>
                  </Field>
                  <Field label={t("fonction")} className="sm:col-span-2">
                    <input value={fonction} onChange={(e) => setFonction(e.target.value)} placeholder={t("fonctionPh")} className={FIELD} />
                  </Field>
                </div>

                <div>
                  <p className="mb-3 text-sm font-semibold text-content">{t("method")}</p>
                  <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {offer.online_methods.map((value) => (
                      <button
                        key={value}
                        type="button"
                        onClick={() => setMethod(value)}
                        aria-pressed={method === value}
                        title={t(`methods.${value}`)}
                        className={cn(
                          "flex h-20 items-center justify-center rounded-2xl bg-white p-2 ring-2 transition",
                          method === value ? "ring-brand-800 shadow-md" : "ring-black/5 hover:ring-brand-300",
                        )}
                      >
                        <Image src={METHOD_ICONS[value]} alt={t(`methods.${value}`)} width={64} height={64} className="max-h-full w-auto object-contain" />
                      </button>
                    ))}
                    {transfers.map(({ provider }) => {
                      const value = `transfer_${provider}` as const;
                      return (
                        <button
                          key={value}
                          type="button"
                          onClick={() => setMethod(value)}
                          aria-pressed={method === value}
                          title={t(`methods.${provider}`)}
                          className={cn(
                            "flex h-20 items-center justify-center rounded-2xl bg-white p-2 ring-2 transition",
                            method === value ? "ring-brand-800 shadow-md" : "ring-black/5 hover:ring-brand-300",
                          )}
                        >
                          <Image src={METHOD_ICONS[provider]} alt={t(`methods.${provider}`)} width={64} height={64} className="max-h-full w-auto object-contain" />
                        </button>
                      );
                    })}
                    <button
                      type="button"
                      onClick={() => setMethod("manual")}
                      aria-pressed={method === "manual"}
                      className={cn(
                        "flex h-20 items-center justify-center rounded-2xl bg-white p-2 text-center text-xs font-semibold uppercase tracking-wide text-brand-900 ring-2 transition",
                        method === "manual" ? "ring-brand-800 shadow-md" : "ring-black/5 hover:ring-brand-300",
                      )}
                    >
                      {t("methods.manual")}
                    </button>
                  </div>
                  {selectedTransfer ? (
                    <div className="mt-3 rounded-2xl bg-gold-50 p-4 ring-1 ring-gold-200">
                      <p className="text-xs text-content-secondary">
                        {t("transferHint", { amount: money(price, locale), method: t(`methods.${selectedTransfer.provider}`) })}
                      </p>
                      <PhoneCopy phone={selectedTransfer.phone} className="mt-3" />
                    </div>
                  ) : (
                    <p className="mt-2 text-xs text-content-secondary">
                      {method === "manual"
                        ? t("manualHint")
                        : method === "stripe"
                          ? t("stripeHint")
                          : method === "paypal"
                            ? t("paypalHint", { amount: paypalEuros(price, locale) })
                            : t("mobileHint")}
                    </p>
                  )}
                </div>

                {error ? <p className="text-sm text-red-700">{error}</p> : null}

                <button
                  type="submit"
                  disabled={busy || photoBusy}
                  className="inline-flex h-12 w-full items-center justify-center rounded-full bg-brand-900 px-6 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800 disabled:opacity-60"
                >
                  {busy ? t("loading") : method === "manual" ? t("submitManual") : selectedTransfer ? t("submitTransfer") : t("submitPay", { amount: money(price, locale) })}
                </button>
              </form>
            )}
          </div>
        </div>
      </section>
    </article>
  );
}

function Field({ label, className, children }: { label: string; className?: string; children: React.ReactNode }) {
  return (
    <label className={cn("block", className)}>
      <span className="mb-1.5 block text-sm font-semibold text-content">{label}</span>
      {children}
    </label>
  );
}

function PhoneCopy({ phone, className }: { phone: string; className?: string }) {
  const t = useTranslations("cardOrder");
  const [copied, setCopied] = useState(false);

  return (
    <div className={cn("flex flex-wrap items-center gap-3", className)}>
      <span className="nh-numeric text-xl font-extrabold tracking-wide text-brand-950" dir="ltr">{phone}</span>
      <button
        type="button"
        onClick={() => {
          void navigator.clipboard?.writeText(phone).then(() => setCopied(true)).catch(() => {});
        }}
        className="inline-flex h-9 items-center rounded-full bg-brand-900 px-4 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800"
      >
        {copied ? t("numberCopied") : t("copyNumber")}
      </button>
    </div>
  );
}

function ManualPending({
  offer,
  price,
  locale,
  provider = null,
  compact = false,
}: {
  offer: Offer;
  price: number;
  locale: string;
  provider?: TransferProvider | null;
  compact?: boolean;
}) {
  const t = useTranslations("cardOrder");
  const { wave_phone: wave, orange_money_phone: orange } = offer.manual;
  const providerPhone = provider === "wave" ? wave : provider === "orange_money" ? orange : null;

  const payNow = <MembershipCardPayNow methods={offer.online_methods} className="mt-4 border-t border-black/5 pt-4" />;

  if (provider && providerPhone) {
    return (
      <div className={cn("rounded-2xl bg-gold-50 p-5 text-sm text-content ring-1 ring-gold-200", compact ? "" : "mt-6")}>
        {compact ? null : <p className="font-semibold">{t("manualPendingTitle")}</p>}
        <p className={compact ? "" : "mt-2"}>
          {t("transferPendingBody", { amount: money(price, locale), method: t(`methods.${provider}`) })}
        </p>
        <PhoneCopy phone={providerPhone} className="mt-3" />
        <p className="mt-3 text-xs text-content-secondary">{t("manualPendingNote")}</p>
        {payNow}
      </div>
    );
  }

  return (
    <div className={cn("rounded-2xl bg-[#f8f9fa] p-5 text-sm text-content", compact ? "" : "mt-6")}>
      {compact ? null : <p className="font-semibold">{t("manualPendingTitle")}</p>}
      <p className={compact ? "" : "mt-2"}>{t("manualPendingBody", { amount: money(price, locale) })}</p>
      {wave || orange ? (
        <ul className="mt-3 space-y-1">
          {wave ? <li>Wave : <span className="nh-numeric font-semibold" dir="ltr">{wave}</span></li> : null}
          {orange ? <li>Orange Money : <span className="nh-numeric font-semibold" dir="ltr">{orange}</span></li> : null}
        </ul>
      ) : null}
      <p className="mt-3 text-xs text-content-secondary">{t("manualPendingNote")}</p>
      {payNow}
    </div>
  );
}

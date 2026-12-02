"use client";

import { useEffect, useState, type ChangeEvent, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";

import { PageHeading } from "@/components/layout/page-heading";
import { useRouter } from "@/i18n/routing";
import { api } from "@/lib/api";
import { readEditorial } from "@/lib/editorial";
import { useAuth } from "@/hooks/useAuth";
import type { PortalStudent, ProgressStep } from "@/hooks/useProgressPortal";
import {
  useDahiraGroup,
  type DahiraMeetingItem,
  type DahiraPaymentMethod,
  type DahiraScheduleItem,
} from "@/hooks/useDahiraGroup";
import { cn } from "@/lib/utils";
import { AlertSection } from "@/components/account/account-extras";
import { MemberChatPanel } from "@/components/account/member-chat";
import { MembershipCardPanel } from "@/components/account/membership-card";
import { CARD_COUNTRIES } from "@/lib/card-countries";

const ADMIN_URL =
  process.env.NEXT_PUBLIC_ADMIN_URL || "http://127.0.0.1:8000/jj/administration";

const KNOWN_ROLES = [
  "admin",
  "coordinator",
  "secretary",
  "media",
  "section_lead",
  "section_secretary",
  "section_treasurer",
  "section_member",
] as const;

const PANEL_ROLES = new Set<string>([
  "admin",
  "coordinator",
  "secretary",
  "media",
  "section_lead",
  "section_secretary",
  "section_treasurer",
]);

function opensAdmin(user: { is_staff?: boolean; roles?: string[] } | null | undefined): boolean {
  if (!user) return false;
  if (user.is_staff) return true;
  return (user.roles ?? []).some((role) => PANEL_ROLES.has(role));
}

function roleLabel(role: string, t: ReturnType<typeof useTranslations>): string {
  return (KNOWN_ROLES as readonly string[]).includes(role) ? t(`roles.${role}` as any) : role;
}

function i18nText(field: Record<string, string> | string | undefined | null, locale: string): string {
  return readEditorial(field, locale).text;
}

type SectionId = "profile" | "card" | "alerts" | "chat" | "dahira";

type PaymentContacts = { wave?: string; orange_money?: string };

export function DashboardBoard() {
  const locale = useLocale();
  const t = useTranslations("auth");
  const pages = useTranslations("pages.dashboard");
  const router = useRouter();
  const { user, loading, logout } = useAuth();
  const [section, setSection] = useState<SectionId>("profile");
  const [chatUnread, setChatUnread] = useState(0);

  useEffect(() => {
    if (!loading && !user) {
      router.replace("/compte/connexion");
    }
  }, [loading, user, router]);

  useEffect(() => {
    if (!user) return;
    let ignore = false;
    const pull = async () => {
      try {
        const response = await api.get("/community/discussions");
        if (ignore) return;
        const total = Number((response as any)?.meta?.unread_total ?? 0);
        setChatUnread(Number.isFinite(total) ? total : 0);
      } catch {
        /* ignore */
      }
    };
    void pull();
    const timer = window.setInterval(() => void pull(), 15000);
    return () => {
      ignore = true;
      window.clearInterval(timer);
    };
  }, [user]);

  const menu: { id: SectionId; label: string; show: boolean; badge?: number }[] = [
    { id: "profile", label: t("sectionProfile"), show: true },
    { id: "card", label: t("sectionCard"), show: true },
    { id: "chat", label: t("sectionChat"), show: true, badge: chatUnread },
    { id: "alerts", label: t("sectionAlerts"), show: true },
    { id: "dahira", label: t("sectionDahira"), show: !!user?.is_dahira_member },
  ];

  if (loading || !user) {
    return (
      <article>
        <PageHeading eyebrow={pages("eyebrow")} title={pages("title")} lede={pages("lede")} image="/brand/slide-academique.jpg" />
        <div className="nh-container py-16">
          <div className="h-64 animate-pulse rounded-3xl bg-[#f3f4f6]" />
        </div>
      </article>
    );
  }

  return (
    <article>
      <PageHeading eyebrow={pages("eyebrow")} title={pages("title")} lede={pages("lede")} image="/brand/slide-academique.jpg" />

      <section className="bg-[#eef1f4] py-10 sm:py-14">
        <div className="nh-container">
          <div className="grid gap-6 lg:grid-cols-[minmax(0,0.3fr)_minmax(0,0.7fr)]">
            <aside className="space-y-4">
              <div className="rounded-3xl bg-white p-5 shadow-xl shadow-brand-950/5 ring-1 ring-black/5">
                <p className="font-sans text-lg font-extrabold text-content">{t("welcome", { name: user.first_name })}</p>
                <p className="mt-1 text-xs text-content-secondary">
                  {t("memberSince", {
                    date: new Intl.DateTimeFormat(locale === "ar" ? "ar" : locale === "en" ? "en" : "fr-FR", {
                      month: "long",
                      year: "numeric",
                    }).format(new Date(user.created_at)),
                  })}
                </p>
                {user.roles && user.roles.length > 0 ? (
                  <ul className="mt-3 flex flex-wrap gap-1.5">
                    {user.roles.map((role) => (
                      <li
                        key={role}
                        className="rounded-full bg-gold-100/70 px-2.5 py-1 text-[11px] font-semibold text-brand-900"
                      >
                        {roleLabel(role, t)}
                      </li>
                    ))}
                  </ul>
                ) : null}
              </div>

              <nav className="overflow-hidden rounded-3xl bg-white shadow-xl shadow-brand-950/5 ring-1 ring-black/5">
                <ul className="divide-y divide-black/5">
                  {menu
                    .filter((item) => item.show)
                    .map((item) => (
                      <li key={item.id}>
                        <button
                          type="button"
                          onClick={() => setSection(item.id)}
                          className={cn(
                            "flex w-full items-center justify-between gap-2 px-5 py-3.5 text-start text-sm font-semibold transition",
                            section === item.id ? "bg-brand-800 text-white" : "text-content hover:bg-[#f8f9fa]",
                          )}
                        >
                          <span>{item.label}</span>
                          {item.badge && item.badge > 0 ? (
                            <span
                              className={cn(
                                "inline-flex min-w-5 items-center justify-center rounded-full px-1.5 text-[11px] font-bold",
                                section === item.id ? "bg-gold-300 text-brand-950" : "bg-brand-800 text-white",
                              )}
                            >
                              {item.badge > 99 ? "99+" : item.badge}
                            </span>
                          ) : null}
                        </button>
                      </li>
                    ))}
                  {opensAdmin(user) ? (
                    <li>
                      <a
                        href={ADMIN_URL}
                        target="_blank"
                        rel="noreferrer"
                        className="block px-5 py-3.5 text-start text-sm font-semibold text-gold-700 hover:bg-[#f8f9fa]"
                      >
                        {t("goToAdmin")} ↗
                      </a>
                    </li>
                  ) : null}
                  <li>
                    <button
                      type="button"
                      onClick={() => logout()}
                      className="block w-full px-5 py-3.5 text-start text-sm font-semibold text-red-700 hover:bg-[#f8f9fa]"
                    >
                      {t("logout")}
                    </button>
                  </li>
                </ul>
              </nav>
            </aside>

            <div className="rounded-3xl bg-white p-6 shadow-xl shadow-brand-950/5 ring-1 ring-black/5 sm:p-8">
              {section === "profile" ? (
                <ProfileSection user={user} t={t} locale={locale} />
              ) : section === "card" ? (
                <MembershipCardPanel user={user} />
              ) : section === "chat" ? (
                <MemberChatPanel onUnreadChange={setChatUnread} />
              ) : section === "alerts" ? (
                <AlertSection />
              ) : section === "dahira" ? (
                <DahiraSection t={t} locale={locale} />
              ) : null}
            </div>
          </div>
        </div>
      </section>
    </article>
  );
}

function formatCardDate(value: string | null | undefined): string {
  if (!value) return "";
  const date = new Date(value.includes("T") ? value : `${value}T12:00:00`);
  if (Number.isNaN(date.getTime())) return value;
  const d = String(date.getDate()).padStart(2, "0");
  const m = String(date.getMonth() + 1).padStart(2, "0");
  const y = date.getFullYear();
  return `${d}/${m}/${y}`;
}

const FIELD =
  "h-11 w-full rounded-xl border border-black/10 bg-white px-3 text-sm text-content outline-none transition placeholder:text-content-secondary/70 focus:border-brand-500 focus:ring-2 focus:ring-gold-300/50";

const READONLY_FIELD =
  "mt-1 h-11 w-full cursor-default rounded-xl border border-black/10 bg-[#eef0f2] px-3 text-sm text-content-secondary outline-none";

function profilePhotoUrl(user: NonNullable<ReturnType<typeof useAuth>["user"]>): string | null {
  if (user.avatar_url && !user.avatar_url.startsWith("data:")) return user.avatar_url;
  if (user.avatar) {
    if (user.avatar.startsWith("http") || user.avatar.startsWith("/")) return user.avatar;
    return `/storage/${user.avatar}`;
  }
  return null;
}

function ProfileSection({
  user,
  t,
  locale,
}: {
  user: ReturnType<typeof useAuth>["user"];
  t: ReturnType<typeof useTranslations>;
  locale: string;
}) {
  const { updateProfile, updateAvatar, changePassword } = useAuth();
  const router = useRouter();
  const firstNameEditable = !String(user?.first_name ?? "").trim();
  const lastNameEditable = !String(user?.last_name ?? "").trim();
  const emailEditable = !String(user?.email ?? "").trim();
  const phoneEditable = !String(user?.phone ?? "").trim();
  const [firstName, setFirstName] = useState(user?.first_name ?? "");
  const [lastName, setLastName] = useState(user?.last_name ?? "");
  const [email, setEmail] = useState(user?.email ?? "");
  const [phone, setPhone] = useState(user?.phone ?? "");
  const [profileLocale, setProfileLocale] = useState(user?.locale || locale);
  const [birthDate, setBirthDate] = useState(user?.birth_date ?? "");
  const [birthPlace, setBirthPlace] = useState(user?.birth_place ?? "");
  const [cardFonction, setCardFonction] = useState(user?.card_fonction ?? "");
  const [cardCountry, setCardCountry] = useState(user?.card_country || "SN");
  const [busy, setBusy] = useState(false);
  const [photoBusy, setPhotoBusy] = useState(false);
  const [passwordBusy, setPasswordBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [passwordMessage, setPasswordMessage] = useState("");
  const [passwordError, setPasswordError] = useState("");
  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");

  if (!user) return null;

  const photo = profilePhotoUrl(user);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setMessage("");
    setError("");
    try {
      await updateProfile({
        locale: profileLocale,
        ...(firstNameEditable ? { first_name: firstName.trim() } : {}),
        ...(lastNameEditable ? { last_name: lastName.trim() } : {}),
        ...(phoneEditable ? { phone: phone.trim() || null } : {}),
        ...(emailEditable ? { email: email.trim() } : {}),
        birth_date: birthDate.trim() || null,
        birth_place: birthPlace.trim() || null,
        card_fonction: cardFonction.trim() || null,
        card_country: cardCountry || "SN",
      });
      setMessage(t("profileSaved"));
      if (profileLocale !== locale && (profileLocale === "fr" || profileLocale === "en" || profileLocale === "ar")) {
        router.replace("/compte/tableau-de-bord", { locale: profileLocale });
      }
    } catch (err: unknown) {
      const detail = err as { message?: string; data?: { errors?: Record<string, string[]> } };
      const firstFieldError = detail.data?.errors ? Object.values(detail.data.errors)[0]?.[0] : undefined;
      setError(firstFieldError || detail.message || t("profileError"));
    } finally {
      setBusy(false);
    }
  };

  const onPhotoChange = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    setPhotoBusy(true);
    setMessage("");
    setError("");
    try {
      await updateAvatar(file);
      setMessage(t("avatarSaved"));
    } catch (err: unknown) {
      const detail = err as { message?: string; data?: { errors?: Record<string, string[]> } };
      const firstFieldError = detail.data?.errors ? Object.values(detail.data.errors)[0]?.[0] : undefined;
      setError(firstFieldError || detail.message || t("avatarError"));
    } finally {
      setPhotoBusy(false);
    }
  };

  const submitPassword = async (event: FormEvent) => {
    event.preventDefault();
    setPasswordBusy(true);
    setPasswordMessage("");
    setPasswordError("");
    try {
      await changePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });
      setPasswordMessage(t("passwordSaved"));
      setCurrentPassword("");
      setNewPassword("");
      setConfirmPassword("");
    } catch (err: unknown) {
      const detail = err as { message?: string; data?: { errors?: Record<string, string[]> } };
      const firstFieldError = detail.data?.errors ? Object.values(detail.data.errors)[0]?.[0] : undefined;
      setPasswordError(firstFieldError || detail.message || t("passwordError"));
    } finally {
      setPasswordBusy(false);
    }
  };

  const lockedField = READONLY_FIELD;

  return (
    <div className="space-y-8">
      <form onSubmit={submit}>
        <h2 className="font-sans text-2xl font-extrabold text-content">{t("sectionProfile")}</h2>
        <p className="mt-2 text-sm text-content-secondary">{t("profileLockedHint")}</p>

        <div className="mt-6 flex flex-wrap items-center gap-4 rounded-2xl bg-[#f8f9fa] p-4 ring-1 ring-black/5">
          <div className="size-20 overflow-hidden rounded-full border-2 border-gold-300 bg-white shadow-sm">
            {photo ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={photo} alt="" className="size-full object-cover" />
            ) : (
              <div className="flex size-full items-center justify-center text-sm font-bold text-content-secondary">
                {(user.first_name?.[0] || "?").toUpperCase()}
              </div>
            )}
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-sm font-semibold text-content">{t("avatarLabel")}</p>
            <p className="mt-1 text-xs text-content-secondary">{t("avatarHint")}</p>
            <label className="mt-3 inline-flex cursor-pointer items-center justify-center rounded-full bg-brand-900 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800">
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                disabled={photoBusy}
                onChange={(event) => void onPhotoChange(event)}
              />
              {photoBusy ? t("avatarUploading") : t("avatarChoose")}
            </label>
          </div>
        </div>

        <div className="mt-6 grid gap-4 sm:grid-cols-2">
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("firstName")}</span>
            <input
              className={firstNameEditable ? `${FIELD} mt-1` : lockedField}
              value={firstNameEditable ? firstName : user.first_name || "—"}
              onChange={(event) => setFirstName(event.target.value)}
              readOnly={!firstNameEditable}
              required={firstNameEditable}
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("lastName")}</span>
            <input
              className={lastNameEditable ? `${FIELD} mt-1` : lockedField}
              value={lastNameEditable ? lastName : user.last_name || "—"}
              onChange={(event) => setLastName(event.target.value)}
              readOnly={!lastNameEditable}
              required={lastNameEditable}
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("email")}</span>
            {emailEditable ? (
              <>
                <input
                  className={`${FIELD} mt-1`}
                  type="email"
                  value={email}
                  onChange={(event) => setEmail(event.target.value)}
                  placeholder={t("emailPh")}
                  required
                  autoComplete="email"
                />
                <span className="mt-1 block text-xs text-content-secondary">{t("emailAddHint")}</span>
              </>
            ) : (
              <input className={lockedField} value={user.email || "—"} readOnly />
            )}
          </label>
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("phone")}</span>
            {phoneEditable ? (
              <input
                className={`${FIELD} mt-1`}
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
                inputMode="tel"
              />
            ) : (
              <input className={lockedField} value={user.phone || "—"} readOnly />
            )}
          </label>
          <label className="block sm:col-span-2">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("localeLabel")}</span>
            <select className={`${FIELD} mt-1`} value={profileLocale} onChange={(event) => setProfileLocale(event.target.value)}>
              <option value="fr">{t("localeFr")}</option>
              <option value="en">{t("localeEn")}</option>
              <option value="ar">{t("localeAr")}</option>
            </select>
          </label>
        </div>

        <div className="mt-8 border-t border-black/5 pt-6">
          <h3 className="font-sans text-xl font-extrabold text-content">{t("sectionCard")}</h3>
          <p className="mt-2 text-sm text-content-secondary">{t("cardFieldsHint")}</p>
          <div className="mt-5 grid gap-4 sm:grid-cols-2">
            <label className="block">
              <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("cardBirthDate")}</span>
              <input
                className={`${FIELD} mt-1`}
                type="date"
                value={birthDate}
                onChange={(event) => setBirthDate(event.target.value)}
              />
            </label>
            <label className="block">
              <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("cardPlace")}</span>
              <input
                className={`${FIELD} mt-1`}
                value={birthPlace}
                onChange={(event) => setBirthPlace(event.target.value)}
                placeholder={t("cardPlacePh")}
                maxLength={180}
              />
            </label>
            <label className="block">
              <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("cardFonction")}</span>
              <input
                className={`${FIELD} mt-1`}
                value={cardFonction}
                onChange={(event) => setCardFonction(event.target.value)}
                placeholder={t("cardFonctionPh")}
                maxLength={120}
              />
            </label>
            <label className="block">
              <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("cardCountry")}</span>
              <select
                className={`${FIELD} mt-1`}
                value={cardCountry}
                onChange={(event) => setCardCountry(event.target.value)}
              >
                {CARD_COUNTRIES.map((country) => (
                  <option key={country.code} value={country.code}>
                    {country.label}
                  </option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("cardJoined")}</span>
              <input
                className={READONLY_FIELD}
                value={formatCardDate(user.card_joined_at) || "—"}
                readOnly
                tabIndex={-1}
                aria-readonly="true"
              />
            </label>
            <label className="block">
              <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("cardNumber")}</span>
              <input
                className={READONLY_FIELD}
                value={user.membership_number || "—"}
                readOnly
                tabIndex={-1}
                aria-readonly="true"
              />
            </label>
          </div>
        </div>

        {message ? <p className="mt-4 text-sm font-semibold text-brand-800">{message}</p> : null}
        {error ? <p className="mt-4 text-sm font-semibold text-red-700">{error}</p> : null}
        <button
          type="submit"
          disabled={busy}
          className="mt-6 inline-flex h-11 items-center justify-center rounded-full bg-brand-900 px-6 text-xs font-semibold uppercase tracking-wide text-white hover:bg-brand-800 disabled:opacity-60"
        >
          {busy ? t("savingProfile") : t("saveProfile")}
        </button>
      </form>

      <form onSubmit={(event) => void submitPassword(event)} className="border-t border-black/5 pt-8">
        <h3 className="font-sans text-xl font-extrabold text-content">{t("passwordTitle")}</h3>
        <p className="mt-2 text-sm text-content-secondary">{t("passwordHint")}</p>
        <div className="mt-5 grid gap-4 sm:grid-cols-2">
          <label className="block sm:col-span-2">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("currentPassword")}</span>
            <input
              className={`${FIELD} mt-1`}
              type="password"
              autoComplete="current-password"
              value={currentPassword}
              onChange={(event) => setCurrentPassword(event.target.value)}
              required
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("newPassword")}</span>
            <input
              className={`${FIELD} mt-1`}
              type="password"
              autoComplete="new-password"
              value={newPassword}
              onChange={(event) => setNewPassword(event.target.value)}
              minLength={8}
              required
            />
          </label>
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("passwordConfirmation")}</span>
            <input
              className={`${FIELD} mt-1`}
              type="password"
              autoComplete="new-password"
              value={confirmPassword}
              onChange={(event) => setConfirmPassword(event.target.value)}
              minLength={8}
              required
            />
          </label>
        </div>
        {passwordMessage ? <p className="mt-4 text-sm font-semibold text-brand-800">{passwordMessage}</p> : null}
        {passwordError ? <p className="mt-4 text-sm font-semibold text-red-700">{passwordError}</p> : null}
        <button
          type="submit"
          disabled={passwordBusy}
          className="mt-6 inline-flex h-11 items-center justify-center rounded-full border border-brand-900 px-6 text-xs font-semibold uppercase tracking-wide text-brand-900 hover:bg-brand-900 hover:text-white disabled:opacity-60"
        >
          {passwordBusy ? t("passwordSaving") : t("passwordSubmit")}
        </button>
      </form>

      <DeleteAccountSection t={t} />
    </div>
  );
}

function DeleteAccountSection({ t }: { t: ReturnType<typeof useTranslations> }) {
  const { deleteAccount } = useAuth();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [password, setPassword] = useState("");
  const [confirmed, setConfirmed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await deleteAccount(password);
      router.replace("/accueil");
    } catch (err: unknown) {
      const detail = err as { message?: string; data?: { errors?: Record<string, string[]> } };
      const firstFieldError = detail.data?.errors ? Object.values(detail.data.errors)[0]?.[0] : undefined;
      setError(firstFieldError || detail.message || t("deleteAccountError"));
      setBusy(false);
    }
  };

  return (
    <section className="rounded-2xl border border-red-200 bg-red-50/60 p-5">
      <h3 className="font-sans text-xl font-extrabold text-red-800">{t("deleteAccountTitle")}</h3>
      <p className="mt-2 text-sm text-content-secondary">{t("deleteAccountHint")}</p>
      {!open ? (
        <button
          type="button"
          onClick={() => setOpen(true)}
          className="mt-4 inline-flex h-11 items-center justify-center rounded-full border border-red-700 px-6 text-xs font-semibold uppercase tracking-wide text-red-700 hover:bg-red-700 hover:text-white"
        >
          {t("deleteAccountOpen")}
        </button>
      ) : (
        <form onSubmit={(event) => void submit(event)} className="mt-4 space-y-4">
          <label className="block">
            <span className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{t("currentPassword")}</span>
            <input
              className={`${FIELD} mt-1`}
              type="password"
              autoComplete="current-password"
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              required
            />
          </label>
          <label className="flex items-start gap-2 text-sm text-content">
            <input type="checkbox" className="mt-1" checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
            <span>{t("deleteAccountConfirm")}</span>
          </label>
          {error ? <p className="text-sm font-semibold text-red-700">{error}</p> : null}
          <div className="flex flex-wrap gap-3">
            <button
              type="submit"
              disabled={busy || !confirmed || !password}
              className="inline-flex h-11 items-center justify-center rounded-full bg-red-700 px-6 text-xs font-semibold uppercase tracking-wide text-white hover:bg-red-800 disabled:opacity-50"
            >
              {busy ? t("deleteAccountBusy") : t("deleteAccountSubmit")}
            </button>
            <button
              type="button"
              onClick={() => {
                setOpen(false);
                setPassword("");
                setConfirmed(false);
                setError("");
              }}
              className="inline-flex h-11 items-center justify-center rounded-full px-4 text-xs font-semibold uppercase tracking-wide text-content-secondary hover:text-content"
            >
              {t("deleteAccountCancel")}
            </button>
          </div>
        </form>
      )}
    </section>
  );
}

function ChildrenSection({
  user,
  students,
  loading,
  t,
  locale,
}: {
  user: ReturnType<typeof useAuth>["user"];
  students: PortalStudent[];
  loading: boolean;
  t: ReturnType<typeof useTranslations>;
  locale: string;
}) {
  const names = new Map((user?.wards ?? []).map((w) => [w.id, w.full_name]));
  return (
    <div>
      <h2 className="font-sans text-2xl font-extrabold text-content">{t("sectionChildren")}</h2>
      {loading ? (
        <div className="mt-6 h-32 animate-pulse rounded-2xl bg-[#f3f4f6]" />
      ) : students.length === 0 ? (
        <p className="mt-6 rounded-2xl bg-gold-100/60 p-5 text-sm text-brand-950">{t("noChildren")}</p>
      ) : (
        <div className="mt-6 space-y-6">
          {students.map((student) => (
            <div key={student.student_id} className="rounded-2xl bg-[#f8f9fa] p-5 ring-1 ring-black/5">
              <p className="font-sans text-lg font-bold text-content">
                {names.get(student.student_id) || student.student_id}
              </p>
              <StepsList steps={student.steps} t={t} locale={locale} />
            </div>
          ))}
        </div>
      )}
      <FamilyDossiers t={t} locale={locale} onlyWards />
    </div>
  );
}

function ProgressSection({
  steps,
  loading,
  t,
  locale,
}: {
  steps: ProgressStep[];
  loading: boolean;
  t: ReturnType<typeof useTranslations>;
  locale: string;
}) {
  return (
    <div>
      <h2 className="font-sans text-2xl font-extrabold text-content">{t("sectionProgress")}</h2>
      {loading ? (
        <div className="mt-6 h-32 animate-pulse rounded-2xl bg-[#f3f4f6]" />
      ) : steps.length === 0 ? (
        <p className="mt-6 rounded-2xl bg-gold-100/60 p-5 text-sm text-brand-950">{t("noProgress")}</p>
      ) : (
        <StepsList steps={steps} t={t} locale={locale} />
      )}
      <FamilyDossiers t={t} locale={locale} onlyWards={false} />
    </div>
  );
}

type FamilyEnrollment = {
  id: string;
  user_id: string;
  status: string;
  student_name?: string | null;
  promotion?: { name?: Record<string, string>; program?: { name?: Record<string, string> } | null } | null;
};

function FamilyDossiers({
  t,
  locale,
  onlyWards,
}: {
  t: ReturnType<typeof useTranslations>;
  locale: string;
  onlyWards: boolean;
}) {
  const { user } = useAuth();
  const [rows, setRows] = useState<FamilyEnrollment[]>([]);
  const wardKey = (user?.wards ?? []).map((ward) => ward.id).join(",");

  useEffect(() => {
    let cancelled = false;
    const wardIds = new Set(wardKey ? wardKey.split(",") : []);
    api
      .get<FamilyEnrollment[]>("/education/enrollments")
      .then((response) => {
        if (cancelled) return;
        const list = Array.isArray(response.data) ? response.data : [];
        setRows(
          list.filter((row) => (onlyWards ? wardIds.has(row.user_id) : row.user_id === user?.id)),
        );
      })
      .catch(() => {
        if (!cancelled) setRows([]);
      });
    return () => {
      cancelled = true;
    };
  }, [onlyWards, user?.id, wardKey]);

  if (rows.length === 0) return null;

  return (
    <div className="mt-8">
      <h3 className="font-sans text-lg font-bold text-content">{t("dossierTitle")}</h3>
      <ul className="mt-3 space-y-3">
        {rows.map((row) => (
          <li key={row.id} className="rounded-2xl bg-[#f8f9fa] p-4 text-sm text-content ring-1 ring-black/5">
            <p className="font-semibold">{row.student_name || t("dossierStudent")}</p>
            <p className="mt-1">
              {i18nText(row.promotion?.program?.name, locale)} · {i18nText(row.promotion?.name, locale)}
            </p>
            <p className="mt-1">{t(`dossierStatus.${row.status}`)}</p>
          </li>
        ))}
      </ul>
    </div>
  );
}

function StepsList({ steps, t, locale }: { steps: ProgressStep[]; t: ReturnType<typeof useTranslations>; locale: string }) {
  return (
    <ol className="mt-4 space-y-3">
      {steps.map((step, index) => {
        const label = i18nText(step.milestone, locale);
        const statusLabel =
          step.status === "completed"
            ? t("statusCompleted")
            : step.status === "in_progress"
              ? t("statusInProgress")
              : t("statusNotStarted");
        const statusClass =
          step.status === "completed"
            ? "bg-brand-800 text-white"
            : step.status === "in_progress"
              ? "bg-gold-300 text-neutral-900"
              : "bg-black/5 text-content-secondary";
        return (
          <li key={`${label}-${index}`} className="flex items-center justify-between gap-3 rounded-xl bg-white p-3.5 ring-1 ring-black/5">
            <div>
              <p className="text-sm font-semibold text-content">{label}</p>
              {step.certificate_code ? (
                <p className="mt-0.5 text-xs text-content-secondary">{t("certificateCode", { code: step.certificate_code })}</p>
              ) : null}
            </div>
            <span className={cn("shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold", statusClass)}>
              {statusLabel}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

function formatXof(amountMinor: number, locale: string): string {
  try {
    return new Intl.NumberFormat(locale === "ar" ? "ar" : locale === "en" ? "en" : "fr-FR", {
      style: "currency",
      currency: "XOF",
      maximumFractionDigits: 0,
    }).format(amountMinor);
  } catch {
    return `${amountMinor} XOF`;
  }
}

function DahiraSection({
  t,
  locale,
}: {
  t: ReturnType<typeof useTranslations>;
  locale: string;
}) {
  const [groups, setGroups] = useState<{ id: string; name: string }[]>([]);
  const [loadingGroups, setLoadingGroups] = useState(true);

  useEffect(() => {
    let ignore = false;
    api
      .getMyDahiraGroups()
      .then((body: unknown) => {
        if (ignore) return;
        const list = Array.isArray(body) ? body : [];
        setGroups(
          list.map((group: { id: string; name_i18n?: Record<string, string>; name?: string }) => ({
            id: group.id,
            name: i18nText(group.name_i18n, locale) || group.name || group.id,
          })),
        );
      })
      .catch(() => {
        if (!ignore) setGroups([]);
      })
      .finally(() => {
        if (!ignore) setLoadingGroups(false);
      });
    return () => {
      ignore = true;
    };
  }, [locale]);

  return (
    <div>
      <h2 className="font-sans text-2xl font-extrabold text-content">{t("sectionDahira")}</h2>
      {loadingGroups ? (
        <div className="mt-6 h-32 animate-pulse rounded-2xl bg-[#f3f4f6]" />
      ) : groups.length === 0 ? (
        <p className="mt-6 rounded-2xl bg-gold-100/60 p-5 text-sm text-brand-950">{t("noDahira")}</p>
      ) : (
        <div className="mt-6 space-y-8">
          {groups.map((group) => (
            <DahiraGroupCard key={group.id} groupId={group.id} groupName={group.name} t={t} locale={locale} />
          ))}
        </div>
      )}
    </div>
  );
}

const SCHEDULE_STATUS_STYLES: Record<string, string> = {
  paid: "bg-brand-800 text-white",
  processing: "bg-gold-300 text-neutral-900",
  overdue: "bg-red-600 text-white",
  due: "bg-black/5 text-content-secondary",
};

function scheduleStatusLabel(status: string, t: ReturnType<typeof useTranslations>): string {
  switch (status) {
    case "paid":
      return t("dahiraStatusPaid");
    case "processing":
      return t("dahiraStatusProcessing");
    case "overdue":
      return t("dahiraStatusOverdue");
    default:
      return t("dahiraStatusDue");
  }
}

function formatDate(value: string, locale: string): string {
  try {
    return new Intl.DateTimeFormat(locale === "ar" ? "ar" : locale === "en" ? "en" : "fr-FR", {
      day: "2-digit",
      month: "long",
      year: "numeric",
    }).format(new Date(value));
  } catch {
    return value;
  }
}

function paymentAppUrl(provider: "wave" | "orange_money", isAppleMobile: boolean): string {
  if (provider === "wave") {
    return isAppleMobile
      ? "https://apps.apple.com/fr/app/wave-mobile-money/id1523884528"
      : "https://play.google.com/store/apps/details?id=com.wave.personal";
  }

  return isAppleMobile
    ? "https://apps.apple.com/us/app/orange-money-senegal/id1447224280"
    : "https://play.google.com/store/apps/details?id=com.orange.mobile.orangemoney.clone";
}

function DahiraGroupCard({
  groupId,
  groupName,
  t,
  locale,
}: {
  groupId: string;
  groupName: string;
  t: ReturnType<typeof useTranslations>;
  locale: string;
}) {
  const { schedules, meetings, treasury, isTreasurer, canRecordPayments, loading, payingId, payError, pay } = useDahiraGroup(groupId);
  const [paymentContacts, setPaymentContacts] = useState<PaymentContacts>({});
  const [isAppleMobile, setIsAppleMobile] = useState(false);

  useEffect(() => {
    let ignore = false;
    setIsAppleMobile(/iPhone|iPad|iPod/i.test(navigator.userAgent));
    api.getPublicSettings().then((settings: any) => {
      if (!ignore) setPaymentContacts(settings?.payment_contacts ?? {});
    }).catch(() => {
      if (!ignore) setPaymentContacts({});
    });
    return () => { ignore = true; };
  }, []);

  return (
    <div className="rounded-2xl bg-[#f8f9fa] p-5 ring-1 ring-black/5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="font-sans text-lg font-bold text-content">{groupName}</p>
        {isTreasurer ? (
          <span className="rounded-full bg-gold-100/70 px-2.5 py-1 text-[11px] font-semibold text-brand-900">
            {t("dahiraTreasurerBadge")}
          </span>
        ) : null}
      </div>

      {loading ? (
        <div className="mt-4 h-24 animate-pulse rounded-xl bg-black/5" />
      ) : (
        <div className="mt-5 space-y-6">
          {isTreasurer && treasury ? (
            <div className="rounded-xl bg-brand-900 p-4 text-white">
              <p className="text-xs font-semibold uppercase tracking-wide text-gold-300">{t("dahiraBalance")}</p>
              <p className="mt-1 font-sans text-xl font-extrabold">{formatXof(treasury.balance_minor, locale)}</p>
              {treasury.entries.length > 0 ? (
                <div className="mt-4 border-t border-white/10 pt-3">
                  <p className="text-[11px] font-semibold uppercase tracking-wide text-white/70">
                    {t("dahiraTreasuryEntries")}
                  </p>
                  <ul className="mt-2 space-y-1.5">
                    {treasury.entries.slice(0, 5).map((entry) => (
                      <li key={entry.id} className="flex items-center justify-between gap-3 text-xs text-white/90">
                        <span className="truncate">{entry.label}</span>
                        <span className={cn("shrink-0 font-semibold", entry.direction === "in" ? "text-emerald-300" : "text-red-300")}>
                          {entry.direction === "in" ? "+" : "-"}
                          {formatXof(entry.amount_minor, locale)}
                        </span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : null}
            </div>
          ) : null}

          <div>
            <p className="text-xs font-semibold uppercase tracking-wide text-content-secondary">
              {t("dahiraContributions")}
            </p>
            {schedules.length === 0 ? (
              <p className="mt-3 rounded-xl bg-white p-4 text-sm text-content-secondary ring-1 ring-black/5">
                {t("dahiraNoContributions")}
              </p>
            ) : (
              <ul className="mt-3 space-y-2.5">
                {schedules.map((schedule) => (
                  <ScheduleRow
                    key={schedule.id}
                    schedule={schedule}
                    t={t}
                    locale={locale}
                    paying={payingId === schedule.id}
                    canRecordPayments={canRecordPayments}
                    paymentContacts={paymentContacts}
                    isAppleMobile={isAppleMobile}
                    onRecord={(data) => pay(schedule.id, data)}
                  />
                ))}
              </ul>
            )}
            {payError ? (
              <p className="mt-3 text-sm text-red-700">{t("dahiraPaymentError", { error: payError })}</p>
            ) : null}
          </div>

          <div>
            <p className="text-xs font-semibold uppercase tracking-wide text-content-secondary">
              {t("dahiraUpcomingMeetings")}
            </p>
            {meetings.length === 0 ? (
              <p className="mt-3 rounded-xl bg-white p-4 text-sm text-content-secondary ring-1 ring-black/5">
                {t("dahiraNoMeetings")}
              </p>
            ) : (
              <ul className="mt-3 space-y-2.5">
                {meetings.slice(0, 5).map((meeting: DahiraMeetingItem) => (
                  <li key={meeting.id} className="rounded-xl bg-white p-3.5 ring-1 ring-black/5">
                    <p className="text-sm font-semibold text-content">{meeting.title}</p>
                    <p className="mt-0.5 text-xs text-content-secondary">
                      {formatDate(meeting.starts_at, locale)}
                      {meeting.location ? ` · ${meeting.location}` : ""}
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

function ScheduleRow({
  schedule,
  t,
  locale,
  paying,
  canRecordPayments,
  paymentContacts,
  isAppleMobile,
  onRecord,
}: {
  schedule: DahiraScheduleItem;
  t: ReturnType<typeof useTranslations>;
  locale: string;
  paying: boolean;
  canRecordPayments: boolean;
  paymentContacts: PaymentContacts;
  isAppleMobile: boolean;
  onRecord: (data: { method: DahiraPaymentMethod; paid_on: string; note?: string }) => void;
}) {
  const [formOpen, setFormOpen] = useState(false);
  const [method, setMethod] = useState<DahiraPaymentMethod>("cash");
  const [paidOn, setPaidOn] = useState(() => new Date().toISOString().slice(0, 10));
  const [note, setNote] = useState("");
  const [copiedPaymentNumber, setCopiedPaymentNumber] = useState(false);
  const canPay = schedule.status === "due" || schedule.status === "overdue";

  return (
    <li className="rounded-xl bg-white p-3.5 ring-1 ring-black/5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-sm font-semibold text-content">{formatXof(schedule.amount_minor, locale)}</p>
          <p className="mt-0.5 text-xs text-content-secondary">{t("dahiraDueOn", { date: formatDate(schedule.due_on, locale) })}</p>
          {canRecordPayments && schedule.membership?.user ? (
            <p className="mt-1 text-xs font-semibold text-brand-800">
              {schedule.membership.user.first_name} {schedule.membership.user.last_name}
            </p>
          ) : null}
        </div>
        <div className="flex items-center gap-2">
          <span
            className={cn(
              "shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold",
              SCHEDULE_STATUS_STYLES[schedule.status] ?? SCHEDULE_STATUS_STYLES.due,
            )}
          >
            {scheduleStatusLabel(schedule.status, t)}
          </span>
          {canPay && canRecordPayments ? (
            <button
              type="button"
              onClick={() => setFormOpen((v) => !v)}
              disabled={paying}
              className="inline-flex h-8 items-center justify-center rounded-full bg-brand-800 px-3.5 text-[11px] font-semibold uppercase tracking-wide text-white hover:bg-brand-900 disabled:opacity-60"
            >
              {paying ? t("dahiraPaying") : t("dahiraRecordPayment")}
            </button>
          ) : null}
        </div>
      </div>
      {formOpen && canPay && canRecordPayments ? (
        <form
          className="mt-3 grid gap-3 border-t border-black/5 pt-3 sm:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            onRecord({ method, paid_on: paidOn, note: note.trim() || undefined });
            setFormOpen(false);
          }}
        >
          <label className="text-xs font-semibold text-content-secondary">
            {t("dahiraMethodLabel")}
            <select value={method} onChange={(event) => setMethod(event.target.value as DahiraPaymentMethod)} className="mt-1 h-10 w-full rounded-lg border border-black/10 bg-white px-3 text-sm text-content">
              <option value="cash">{t("dahiraMethodCash")}</option>
              <option value="bank_transfer">{t("dahiraMethodBankTransfer")}</option>
              <option value="wave">{t("dahiraMethodWave")}</option>
              <option value="orange_money">{t("dahiraMethodOrangeMoney")}</option>
            </select>
          </label>
          <label className="text-xs font-semibold text-content-secondary">
            {t("dahiraPaidOn")}
            <input type="date" max={new Date().toISOString().slice(0, 10)} required value={paidOn} onChange={(event) => setPaidOn(event.target.value)} className="mt-1 h-10 w-full rounded-lg border border-black/10 bg-white px-3 text-sm text-content" />
          </label>
          <label className="text-xs font-semibold text-content-secondary sm:col-span-2">
            {t("dahiraPaymentNote")}
            <input value={note} onChange={(event) => setNote(event.target.value)} maxLength={500} className="mt-1 h-10 w-full rounded-lg border border-black/10 bg-white px-3 text-sm text-content" />
          </label>
          <button type="submit" disabled={paying} className="inline-flex h-10 items-center justify-center rounded-full bg-gold-300 px-4 text-xs font-bold text-brand-950 disabled:opacity-60 sm:col-span-2">
            {t("dahiraConfirmReceived")}
          </button>
        </form>
      ) : null}
      {canPay && !canRecordPayments ? (
        <div className="mt-3 border-t border-black/5 pt-3">
          <p className="text-xs text-content-secondary">{t("dahiraOfflinePayment")}</p>
          <div className="mt-3 flex flex-wrap gap-2">
            {(["wave", "orange_money"] as const).map((provider) => {
              const phone = paymentContacts[provider];
              if (!phone) return null;
              return (
                <a
                  key={provider}
                  href={paymentAppUrl(provider, isAppleMobile)}
                  target="_blank"
                  rel="noreferrer"
                  onClick={() => {
                    if (navigator.clipboard?.writeText) {
                      void navigator.clipboard.writeText(phone).then(() => setCopiedPaymentNumber(true)).catch(() => {});
                    }
                  }}
                  className="inline-flex min-h-10 items-center justify-center rounded-full bg-[#f3f4f6] px-4 text-xs font-semibold text-brand-900 ring-1 ring-black/5 hover:bg-gold-100/60"
                >
                  {t("dahiraOpenPaymentApp", {
                    method: t(provider === "wave" ? "dahiraMethodWave" : "dahiraMethodOrangeMoney"),
                    phone,
                  })}
                </a>
              );
            })}
          </div>
          {copiedPaymentNumber ? <p className="mt-2 text-xs font-semibold text-brand-800">{t("dahiraPaymentNumberCopied")}</p> : null}
          {!paymentContacts.wave && !paymentContacts.orange_money ? (
            <p className="mt-2 text-xs text-content-secondary">{t("dahiraPaymentNumbersUnavailable")}</p>
          ) : null}
        </div>
      ) : null}
    </li>
  );
}


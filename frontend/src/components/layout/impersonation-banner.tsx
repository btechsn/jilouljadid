"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { api } from "@/lib/api";

const STORAGE_KEY = "impersonating_label";

const ADMIN_URL =
  process.env.NEXT_PUBLIC_ADMIN_URL || "http://127.0.0.1:8000/jj/administration";

export function ImpersonationBanner() {
  const t = useTranslations("auth");
  const [label, setLabel] = useState<string | null>(() => {
    if (typeof window === "undefined") return null;
    consumeImpersonationParams();
    return sessionStorage.getItem(STORAGE_KEY);
  });

  useEffect(() => {
    if (typeof window === "undefined") return;
    consumeImpersonationParams();
    setLabel(sessionStorage.getItem(STORAGE_KEY));
  }, []);

  if (!label) return null;

  const leave = () => {
    sessionStorage.removeItem(STORAGE_KEY);
    api.setToken(null);
    window.location.href = `${ADMIN_URL}/utilisateurs`;
  };

  return (
    <div
      role="status"
      className="sticky top-0 z-[60] flex flex-wrap items-center justify-center gap-3 bg-[#0b5a31] px-4 py-2.5 text-sm text-white shadow-md"
    >
      <span>
        {t("impersonatingAs", { name: label })}
      </span>
      <button
        type="button"
        onClick={leave}
        className="rounded-sm bg-white/15 px-3 py-1 font-semibold underline-offset-2 hover:bg-white/25 hover:underline"
      >
        {t("leaveImpersonation")}
      </button>
    </div>
  );
}

export function consumeImpersonationParams(): boolean {
  if (typeof window === "undefined") return false;

  const params = new URLSearchParams(window.location.search);
  const token = params.get("impersonate_token");
  if (!token) return false;

  const name = params.get("impersonate_label") || "membre";
  sessionStorage.setItem(STORAGE_KEY, name);
  api.setToken(token);

  params.delete("impersonate_token");
  params.delete("impersonate_label");
  const qs = params.toString();
  const next = window.location.pathname + (qs ? `?${qs}` : "") + window.location.hash;
  window.history.replaceState({}, "", next);

  return true;
}

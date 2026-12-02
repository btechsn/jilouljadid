"use client";

import { useEffect, useState } from "react";

/** Marqueur ajouté à l’agent utilisateur par l’application mobile (mobile/capacitor.config.json). */
const APP_MARKER = "JiloulJadidApp";

/** Domaine hors application : Capacitor l’ouvre dans le navigateur du téléphone. */
export const OUTSIDE_APP_ORIGIN = "https://www.jilouljadid.com";

export function isNativeIosApp(): boolean {
  if (typeof navigator === "undefined") return false;
  const ua = navigator.userAgent;
  return ua.includes(APP_MARKER) && /iPhone|iPad|iPod|Macintosh/.test(ua);
}

/** Vrai seulement après le montage, pour garder le même rendu que le serveur. */
export function useNativeIosApp(): boolean {
  const [value, setValue] = useState(false);
  useEffect(() => {
    setValue(isNativeIosApp());
  }, []);
  return value;
}

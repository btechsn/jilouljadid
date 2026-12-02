'use client';

import { useEffect, useState } from 'react';
import { fetchApiJson, unwrapItem, unwrapList, unwrapMeta } from '@/lib/api-fetch';
import type { I18nField } from '@/types/api';

export interface LibraryItem {
  id: string;
  slug: string;
  title: I18nField;
  description?: I18nField | null;
  author?: string | null;
  tradition: string;
  kind: string;
  language?: string | null;
  external_url?: string | null;
  cover_url?: string | null;
  download_count?: number;
  display_order?: number;
  cover_tone?: 'gold' | 'green' | 'cream' | string;
  file_size_bytes?: number | null;
}

export function useLibrary(options: {
  q?: string;
  tradition?: string;
  kind?: string;
  perPage?: number;
} = {}) {
  const { q, tradition, kind, perPage = 24 } = options;
  const [data, setData] = useState<LibraryItem[]>([]);
  const [meta, setMeta] = useState<ReturnType<typeof unwrapMeta>>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<Error | null>(null);

  useEffect(() => {
    let cancelled = false;
    const load = async () => {
      try {
        setIsLoading(true);
        setError(null);
        const params = new URLSearchParams();
        if (q?.trim()) params.set('q', q.trim());
        if (tradition) params.set('tradition', tradition);
        if (kind) params.set('kind', kind);
        params.set('per_page', String(perPage));
        const body = await fetchApiJson(`/resources/library?${params}`);
        if (cancelled) return;
        if (!body) {
          setData([]);
          setError(new Error('Impossible de charger la bibliothèque'));
          return;
        }
        setData(unwrapList<LibraryItem>(body));
        setMeta(unwrapMeta(body));
      } catch (err) {
        if (!cancelled) {
          setError(err instanceof Error ? err : new Error('Erreur inconnue'));
          setData([]);
        }
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    };
    load();
    return () => {
      cancelled = true;
    };
  }, [q, tradition, kind, perPage]);

  return { data, meta, isLoading, error };
}

export function useLibraryItem(slug: string) {
  const [data, setData] = useState<LibraryItem | null>(null);
  const [isLoading, setIsLoading] = useState(Boolean(slug));
  const [error, setError] = useState<Error | null>(null);

  useEffect(() => {
    if (!slug) {
      setData(null);
      setIsLoading(false);
      setError(new Error('Slug manquant'));
      return;
    }

    let cancelled = false;
    const load = async () => {
      try {
        setIsLoading(true);
        setError(null);
        const body = await fetchApiJson(`/resources/library/${encodeURIComponent(slug)}`);
        if (cancelled) return;
        const item = unwrapItem<LibraryItem>(body);
        if (!item) {
          setData(null);
          setError(new Error('Ouvrage introuvable'));
          return;
        }
        setData(item);
      } catch (err) {
        if (!cancelled) {
          setData(null);
          setError(err instanceof Error ? err : new Error('Erreur inconnue'));
        }
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    };
    void load();
    return () => {
      cancelled = true;
    };
  }, [slug]);

  return { data, isLoading, error };
}

export async function requestLibraryDownload(slug: string): Promise<string | null> {
  const body = await fetchApiJson(`/resources/library/${encodeURIComponent(slug)}/download`, {
    method: 'POST',
  });
  if (!body || typeof body !== 'object') return null;
  return (body as { url?: string | null }).url || null;
}

export function formatFileSize(bytes?: number | null, locale = 'fr'): string | null {
  if (!bytes || bytes <= 0) return null;
  const units = ['o', 'Ko', 'Mo', 'Go'];
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  const rounded = value >= 10 || unit === 0 ? Math.round(value) : Math.round(value * 10) / 10;
  return `${rounded.toLocaleString(locale)} ${units[unit]}`;
}

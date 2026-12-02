"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";

import { cn } from "@/lib/utils";

type PdfDocumentProxy = import("pdfjs-dist").PDFDocumentProxy;

const WORKER_SRC = `https://unpkg.com/pdfjs-dist@4.10.38/build/pdf.worker.min.mjs`;

/**
 * Visionneuse PDF page par page (Range requests) — évite de télécharger
 * des ouvrages de 50–150 Mo d’un coup sur mobile.
 */
export function LibraryPdfReader({
  url,
  title,
  onClose,
}: {
  url: string;
  title: string;
  onClose: () => void;
}) {
  const t = useTranslations("library.reader");
  const canvasRef = useRef<HTMLCanvasElement | null>(null);
  const containerRef = useRef<HTMLDivElement | null>(null);
  const docRef = useRef<PdfDocumentProxy | null>(null);
  const renderTaskRef = useRef<{ cancel: () => void } | null>(null);

  const [page, setPage] = useState(1);
  const [pageCount, setPageCount] = useState(0);
  const [zoom, setZoom] = useState(1);
  const [status, setStatus] = useState<"loading" | "ready" | "error">("loading");
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [pageInput, setPageInput] = useState("1");

  const paint = useCallback(async (doc: PdfDocumentProxy, pageNumber: number, scale: number) => {
    const canvas = canvasRef.current;
    const container = containerRef.current;
    if (!canvas || !container) return;

    renderTaskRef.current?.cancel();
    renderTaskRef.current = null;

    const pdfPage = await doc.getPage(pageNumber);
    const base = pdfPage.getViewport({ scale: 1 });
    const widthBudget = Math.max(280, container.clientWidth - 16);
    const fit = widthBudget / base.width;
    const viewport = pdfPage.getViewport({ scale: fit * scale });

    const context = canvas.getContext("2d", { alpha: false });
    if (!context) return;

    const ratio = Math.min(2, window.devicePixelRatio || 1);
    canvas.width = Math.floor(viewport.width * ratio);
    canvas.height = Math.floor(viewport.height * ratio);
    canvas.style.width = `${Math.floor(viewport.width)}px`;
    canvas.style.height = `${Math.floor(viewport.height)}px`;
    context.setTransform(ratio, 0, 0, ratio, 0, 0);

    const task = pdfPage.render({ canvasContext: context, viewport });
    renderTaskRef.current = task;
    try {
      await task.promise;
    } catch (error) {
      if ((error as { name?: string })?.name === "RenderingCancelledException") return;
      throw error;
    }
  }, []);

  useEffect(() => {
    let cancelled = false;

    const load = async () => {
      setStatus("loading");
      setErrorMessage(null);
      try {
        const pdfjs = await import("pdfjs-dist");
        pdfjs.GlobalWorkerOptions.workerSrc = WORKER_SRC;

        const loadingTask = pdfjs.getDocument({
          url,
          // Ne pas précharger tout le fichier : pages à la demande via Range.
          disableAutoFetch: true,
          disableStream: false,
          rangeChunkSize: 65536,
          withCredentials: false,
        });

        const doc = await loadingTask.promise;
        if (cancelled) {
          void doc.destroy();
          return;
        }

        docRef.current = doc;
        setPageCount(doc.numPages);
        setPage(1);
        setPageInput("1");
        setStatus("ready");
        await paint(doc, 1, 1);
      } catch (error) {
        if (cancelled) return;
        setStatus("error");
        setErrorMessage(error instanceof Error ? error.message : "PDF error");
      }
    };

    void load();

    return () => {
      cancelled = true;
      renderTaskRef.current?.cancel();
      const doc = docRef.current;
      docRef.current = null;
      if (doc) void doc.destroy();
    };
  }, [url, paint]);

  useEffect(() => {
    const doc = docRef.current;
    if (!doc || status !== "ready") return;
    let cancelled = false;
    const run = async () => {
      try {
        await paint(doc, page, zoom);
      } catch (error) {
        if (cancelled) return;
        if ((error as { name?: string })?.name === "RenderingCancelledException") return;
        setErrorMessage(error instanceof Error ? error.message : t("error"));
      }
    };
    void run();
    return () => {
      cancelled = true;
    };
  }, [page, zoom, paint, status, t]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
      if (event.key === "ArrowRight" || event.key === "PageDown") {
        event.preventDefault();
        setPage((current) => Math.min(pageCount || current, current + 1));
      }
      if (event.key === "ArrowLeft" || event.key === "PageUp") {
        event.preventDefault();
        setPage((current) => Math.max(1, current - 1));
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose, pageCount]);

  useEffect(() => {
    setPageInput(String(page));
  }, [page]);

  useEffect(() => {
    const previous = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.body.style.overflow = previous;
    };
  }, []);

  const goToInput = () => {
    const next = Number.parseInt(pageInput, 10);
    if (!Number.isFinite(next)) {
      setPageInput(String(page));
      return;
    }
    setPage(Math.min(pageCount, Math.max(1, next)));
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label={title}
      className="fixed inset-0 z-[120] flex flex-col bg-brand-950/95 text-white"
    >
      <header className="flex shrink-0 items-center gap-2 border-b border-white/10 px-3 py-2 sm:px-4">
        <button
          type="button"
          onClick={onClose}
          className="inline-flex size-10 items-center justify-center rounded-full border border-white/20 text-lg leading-none hover:bg-white/10"
          aria-label={t("close")}
        >
          ×
        </button>
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-semibold">{title}</p>
          <p className="text-[0.7rem] text-white/60">{t("progressiveHint")}</p>
        </div>
        <a
          href={url}
          target="_blank"
          rel="noopener noreferrer"
          className="hidden rounded-full border border-white/20 px-3 py-1.5 text-[0.7rem] font-semibold uppercase tracking-wide hover:bg-white/10 sm:inline-flex"
        >
          {t("openExternal")}
        </a>
      </header>

      <div ref={containerRef} className="relative min-h-0 flex-1 overflow-auto">
        {status === "loading" ? (
          <div className="flex h-full flex-col items-center justify-center gap-3 px-6 text-center">
            <div className="size-10 animate-spin rounded-full border-2 border-gold-300 border-t-transparent" />
            <p className="text-sm text-white/80">{t("loadingDoc")}</p>
          </div>
        ) : null}
        {status === "error" ? (
          <div className="flex h-full flex-col items-center justify-center gap-4 px-6 text-center">
            <p className="max-w-md text-sm text-red-200">{errorMessage || t("error")}</p>
            <a
              href={url}
              target="_blank"
              rel="noopener noreferrer"
              className="rounded-full bg-gold-300 px-5 py-2.5 text-xs font-semibold uppercase tracking-wide text-brand-950"
            >
              {t("openExternal")}
            </a>
          </div>
        ) : null}
        <div
          className={cn(
            "flex min-h-full justify-center px-2 py-3",
            status !== "ready" && "pointer-events-none opacity-0",
          )}
        >
          <canvas ref={canvasRef} className="max-w-full rounded bg-white shadow-lg" />
        </div>
      </div>

      <footer className="flex shrink-0 flex-wrap items-center justify-center gap-2 border-t border-white/10 bg-brand-950 px-3 py-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))]">
        <button
          type="button"
          disabled={page <= 1 || status !== "ready"}
          onClick={() => setPage((current) => Math.max(1, current - 1))}
          className="inline-flex h-10 min-w-10 items-center justify-center rounded-full bg-white/10 px-3 text-sm font-semibold disabled:opacity-30"
        >
          {t("prev")}
        </button>

        <form
          className="flex items-center gap-1.5 text-sm"
          onSubmit={(event) => {
            event.preventDefault();
            goToInput();
          }}
        >
          <input
            inputMode="numeric"
            value={pageInput}
            onChange={(event) => setPageInput(event.target.value)}
            onBlur={goToInput}
            aria-label={t("page")}
            className="h-10 w-14 rounded-full border border-white/20 bg-transparent text-center text-sm outline-none focus:border-gold-300"
          />
          <span className="text-white/60">/ {pageCount || "—"}</span>
        </form>

        <button
          type="button"
          disabled={page >= pageCount || status !== "ready"}
          onClick={() => setPage((current) => Math.min(pageCount, current + 1))}
          className="inline-flex h-10 min-w-10 items-center justify-center rounded-full bg-white/10 px-3 text-sm font-semibold disabled:opacity-30"
        >
          {t("next")}
        </button>

        <div className="ms-1 flex items-center gap-1">
          <button
            type="button"
            disabled={zoom <= 0.75 || status !== "ready"}
            onClick={() => setZoom((value) => Math.max(0.75, Math.round((value - 0.25) * 100) / 100))}
            className="inline-flex size-10 items-center justify-center rounded-full bg-white/10 text-lg disabled:opacity-30"
            aria-label={t("zoomOut")}
          >
            −
          </button>
          <button
            type="button"
            disabled={zoom >= 2.5 || status !== "ready"}
            onClick={() => setZoom((value) => Math.min(2.5, Math.round((value + 0.25) * 100) / 100))}
            className="inline-flex size-10 items-center justify-center rounded-full bg-white/10 text-lg disabled:opacity-30"
            aria-label={t("zoomIn")}
          >
            +
          </button>
        </div>
      </footer>
    </div>
  );
}

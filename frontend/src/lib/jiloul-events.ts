import type { EventCard } from "@/components/mosque/event-board";

/** Ancien fallback statique retiré — les événements viennent uniquement de l’API BO. */
export function jiloulEvents(_locale: string): EventCard[] {
  return [];
}

export function getJiloulEvent(_locale: string, _id: string): EventCard | undefined {
  return undefined;
}

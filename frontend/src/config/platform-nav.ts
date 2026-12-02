/**
 * Carte du site public.
 * Accueil · Événements · Communauté · Médiathèque (galerie + bibliothèque) · Contact
 */
export const PLATFORM_NAV = [
  {
    id: "about",
    href: "/accueil",
    items: [{ href: "/accueil", key: "about" }],
  },
  {
    id: "events",
    href: "/evenements",
    items: [
      { href: "/evenements", key: "eventsPage" },
      { href: "/direct", key: "live" },
    ],
  },
  {
    id: "community",
    href: "/communaute",
    items: [{ href: "/communaute", key: "community" }],
  },
  {
    id: "media",
    href: "/mediatheque",
    items: [
      { href: "/mediatheque", key: "media" },
      { href: "/mediatheque/bibliotheque", key: "library" },
    ],
  },
  {
    id: "contact",
    href: "/contact",
    items: [{ href: "/contact", key: "contact" }],
  },
] as const;

export type PlatformGroup = (typeof PLATFORM_NAV)[number];

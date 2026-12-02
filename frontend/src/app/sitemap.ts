import type { MetadataRoute } from "next";

const LOCALES = ["fr", "en", "ar"] as const;

const PATHS = [
  "",
  "/accueil",
  "/evenements",
  "/direct",
  "/communaute",
  "/mediatheque",
  "/mediatheque/bibliotheque",
  "/contact",
  "/soutien",
  "/carte-membre",
  "/confidentialite",
  "/suppression-compte",
  "/rejoindre",
  "/imam-day",
];

export default function sitemap(): MetadataRoute.Sitemap {
  const origin = process.env.NEXT_PUBLIC_SITE_URL || "https://jilouljadid.com";

  return PATHS.flatMap((path) =>
    LOCALES.map((locale) => ({
      url: `${origin}/${locale}${path}`,
      alternates: {
        languages: {
          fr: `${origin}/fr${path}`,
          en: `${origin}/en${path}`,
          ar: `${origin}/ar${path}`,
        },
      },
    })),
  );
}

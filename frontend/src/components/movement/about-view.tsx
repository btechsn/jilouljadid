import Image from "next/image";
import { getTranslations } from "next-intl/server";

import { BannerSlider, type BannerSlide } from "@/components/layout/banner-slider";
import { LiveAnnouncementBar } from "@/components/layout/live-announcement-bar";
import { PartnersMarquee, type PartnerLogo } from "@/components/layout/partners-marquee";
import { TestimonialsCarousel, type TestimonialCard } from "@/components/layout/testimonials-carousel";
import { AboutShortcuts } from "@/components/movement/about-shortcuts";

type Locale = "fr" | "en" | "ar";

const FALLBACK_VOICES: Record<Locale, TestimonialCard[]> = {
  fr: [
    {
      id: "babacar",
      author: "Babacar Seck",
      relation: "Membre",
      content: "Jiloul Jadid m’a donné un cadre clair pour servir la jeunesse et rester fidèle à la voie.",
    },
    {
      id: "diankha",
      author: "Ibrahima Diankha",
      relation: "Membre",
      content: "Dans le mouvement, j’ai trouvé des frères engagés, des actions concrètes et une vraie fraternité.",
    },
    {
      id: "deme",
      author: "Ibrahima Deme",
      relation: "Membre",
      content: "Les sections et les événements de Jiloul Jadid m’aident à avancer, ici à Dakar comme ailleurs.",
    },
    {
      id: "assane",
      author: "Imam Assane Cissé Gueye",
      relation: "Imam",
      content: "Ce mouvement porte l’esprit de la Fayda auprès des nouvelles générations, avec sérieux et lumière.",
    },
    {
      id: "yacine",
      author: "Yacine Cissé",
      relation: "Membre",
      content: "Avec Jiloul Jadid, on apprend à unir les rangs et à servir autour de Seydina Aliou Cissé.",
    },
    {
      id: "sophie",
      author: "Sophie Sow",
      relation: "Membre",
      content: "Jiloul Jadid m’a appris à m’engager avec les sœurs et à vivre la voie au quotidien.",
    },
  ],
  en: [
    {
      id: "babacar",
      author: "Babacar Seck",
      relation: "Member",
      content: "Jiloul Jadid gave me a clear framework to serve the youth and stay true to the path.",
    },
    {
      id: "diankha",
      author: "Ibrahima Diankha",
      relation: "Member",
      content: "In the movement I found committed brothers, concrete action and true brotherhood.",
    },
    {
      id: "deme",
      author: "Ibrahima Deme",
      relation: "Member",
      content: "Jiloul Jadid’s sections and events help me move forward, in Dakar and beyond.",
    },
    {
      id: "assane",
      author: "Imam Assane Cissé Gueye",
      relation: "Imam",
      content: "This movement carries the spirit of the Fayda to new generations, with seriousness and light.",
    },
    {
      id: "yacine",
      author: "Yacine Cissé",
      relation: "Member",
      content: "With Jiloul Jadid we learn to unite the ranks and to serve around Seydina Aliou Cissé.",
    },
    {
      id: "sophie",
      author: "Sophie Sow",
      relation: "Member",
      content: "Jiloul Jadid taught me to engage with the sisters and to live the path every day.",
    },
  ],
  ar: [
    {
      id: "babacar",
      author: "Babacar Seck",
      relation: "عضو",
      content: "منحني جيلول جديد إطاراً واضحاً لخدمة الشباب والثبات على الطريق.",
    },
    {
      id: "diankha",
      author: "Ibrahima Diankha",
      relation: "عضو",
      content: "وجدت في الحركة إخوة ملتزمين وعملاً ملموساً وأخوة حقيقية.",
    },
    {
      id: "deme",
      author: "Ibrahima Deme",
      relation: "عضو",
      content: "أقسام جيلول جديد وفعالياته تعينني على التقدم، في دكار وخارجها.",
    },
    {
      id: "assane",
      author: "Imam Assane Cissé Gueye",
      relation: "إمام",
      content: "تحمل هذه الحركة روح الفيضة إلى الأجيال الجديدة، بجدية ونور.",
    },
    {
      id: "yacine",
      author: "Yacine Cissé",
      relation: "عضو",
      content: "مع جيلول جديد نتعلم توحيد الصفوف والخدمة حول سيدنا عليو سيسي.",
    },
    {
      id: "sophie",
      author: "Sophie Sow",
      relation: "عضو",
      content: "علمني جيلول جديد الالتزام مع الأخوات وعيش الطريق يومياً.",
    },
  ],
};

const FALLBACK_PARTNERS: PartnerLogo[] = [
  { id: "imams", name: "Association des Imams du Sénégal", logoUrl: "/brand/slide-priere.jpg", websiteUrl: null },
  { id: "biblio", name: "Bibliothèque Islamique de Dakar", logoUrl: "/brand/slide-academique.jpg", websiteUrl: null },
  { id: "radio", name: "Radio Fréquence Islam", logoUrl: "/brand/slide-live.jpg", websiteUrl: null },
];

type Props = {
  locale: string;
  featuredSlides?: BannerSlide[];
  testimonials?: TestimonialCard[];
  partners?: PartnerLogo[];
  founderImageUrl?: string;
};

export async function AboutView({
  locale,
  featuredSlides = [],
  testimonials = [],
  partners = [],
  founderImageUrl = "",
}: Props) {
  const lang: Locale = locale === "en" || locale === "ar" ? locale : "fr";
  const arabic = lang === "ar";
  const t = await getTranslations("pages.accueil");
  const cardT = await getTranslations("cardOrder");

  const slides = featuredSlides;

  const voiceItems = testimonials.length > 0 ? testimonials : FALLBACK_VOICES[lang];
  const partnerItems = partners.length > 0 ? partners : FALLBACK_PARTNERS;

  const points = (() => {
    try {
      const raw = t.raw("points");
      return Array.isArray(raw) ? raw.map(String) : [];
    } catch {
      return [];
    }
  })();

  const aims = [1, 2, 3, 4].map((n) => ({
    title: t(`aim${n}Title` as "aim1Title"),
    text: t(`aim${n}Text` as "aim1Text"),
  }));

  return (
    <article>
      <div className="relative overflow-x-clip">
        <LiveAnnouncementBar />
        {slides.length > 0 ? <BannerSlider slides={slides} /> : null}
        <AboutShortcuts locale={locale} />
      </div>

      <section id="mouvement" className="scroll-mt-24 nh-container grid items-center gap-8 py-16 lg:grid-cols-2">
        <div>
          <h2 className={`font-sans text-3xl font-extrabold tracking-tight text-primary sm:text-4xl ${arabic ? "font-arabic" : ""}`}>
            {t("introTitle")}
          </h2>
          <p className={`mt-4 text-content-secondary ${arabic ? "font-arabic" : ""}`}>{t("introLede")}</p>
          {points.length > 0 ? (
            <ul className={`mt-6 space-y-2 text-small text-content ${arabic ? "font-arabic" : ""}`}>
              {points.map((point) => (
                <li key={point}>{point}</li>
              ))}
            </ul>
          ) : null}
          <a
            href="#objectifs"
            className="mt-6 inline-flex rounded-full bg-primary px-5 py-3 text-small font-semibold text-on-primary transition hover:bg-primary-hover"
          >
            {t("introMore")}
          </a>
        </div>
        <div className="relative min-h-72 overflow-hidden rounded-lg">
          <Image src="/brand/intro-lecon.jpg" alt="" fill sizes="640px" className="object-cover object-center" />
        </div>
      </section>

      <section id="fondateur" className="scroll-mt-24 bg-[#f3f4f6] py-16">
        <div className="nh-container grid items-center gap-10 lg:grid-cols-2 lg:gap-14">
          <div className="relative mx-auto w-full max-w-md lg:mx-0">
            <span aria-hidden="true" className="absolute -start-3 top-6 bottom-6 w-10 rounded-sm bg-primary sm:-start-5 sm:w-14" />
            <div className="relative overflow-hidden rounded-sm bg-white p-3 shadow-[0_8px_30px_rgba(0,0,0,0.08)] sm:p-4">
              <div className="relative aspect-[4/5] w-full overflow-hidden bg-[#f7f3ea]">
                <Image
                  src={founderImageUrl.trim() || "/brand/seydina-aliou.jpg"}
                  alt={t("founderName")}
                  fill
                  unoptimized
                  sizes="(min-width: 64rem) 28vw, 80vw"
                  className="object-cover object-top bg-white"
                />
              </div>
            </div>
          </div>
          <div>
            <p className={`text-small font-semibold uppercase tracking-wide text-primary ${arabic ? "font-arabic" : ""}`}>
              {t("founderEyebrow")}
            </p>
            <h2 className={`mt-2 font-sans text-3xl font-extrabold text-content-accent sm:text-4xl ${arabic ? "font-arabic" : ""}`}>
              {t("founderTitle")}
            </h2>
            <div className={`mt-6 space-y-4 text-content ${arabic ? "font-arabic" : ""}`}>
              <p>{t("founderP1")}</p>
              <p>{t("founderP2")}</p>
              <p>{t("founderP3")}</p>
            </div>
            <p className={`mt-8 text-end text-xl text-content-accent ${arabic ? "font-arabic" : "italic"}`}>
              {t("founderName")}
            </p>
            <p className={`text-end text-small text-content-secondary ${arabic ? "font-arabic" : ""}`}>
              {t("founderLine")}
            </p>
          </div>
        </div>
      </section>

      <section id="objectifs" className="scroll-mt-24 bg-brand-900 py-14 text-white">
        <div className="nh-container">
          <h2 className={`text-center font-sans text-3xl font-extrabold text-white ${arabic ? "font-arabic" : ""}`}>
            {t("aimsTitle")}
          </h2>
          <p className={`mx-auto mt-3 max-w-2xl text-center text-small text-white/75 ${arabic ? "font-arabic" : ""}`}>
            {t("aimsLede")}
          </p>
          <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-2">
            {aims.map((aim) => (
              <article key={aim.title} className="nh-mission-card nh-mission-card--light nh-mission-card--visible">
                <div className="nh-mission-card__inner flex h-full flex-col p-6 text-center">
                  <h3 className={`nh-mission-card__title font-sans text-lg font-bold ${arabic ? "font-arabic" : ""}`}>{aim.title}</h3>
                  <p className={`nh-mission-card__text mt-3 flex-1 text-small ${arabic ? "font-arabic" : ""}`}>{aim.text}</p>
                </div>
              </article>
            ))}
          </div>
        </div>
      </section>

      <section className="bg-[#f3f4f6] py-14">
        <div className="nh-container">
          <h2 className={`text-center font-sans text-3xl font-extrabold text-primary ${arabic ? "font-arabic" : ""}`}>
            {t("testimonialsTitle")}
          </h2>
          <p className={`mx-auto mt-3 max-w-2xl text-center text-small text-content-secondary ${arabic ? "font-arabic" : ""}`}>
            {t("testimonialsLede")}
          </p>
          <TestimonialsCarousel items={voiceItems} />
        </div>
      </section>

      <section className="border-y border-primary/15 bg-primary/[0.06] py-12">
        <div className="nh-container">
          <h2 className={`text-center font-sans text-3xl font-extrabold text-primary ${arabic ? "font-arabic" : ""}`}>
            {t("partnersTitle")}
          </h2>
          <PartnersMarquee items={partnerItems} />
        </div>
      </section>
    </article>
  );
}

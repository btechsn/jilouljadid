import { PageHeading } from "@/components/layout/page-heading";

import type { LegalDocument } from "./legal-content";

export function LegalPage({ doc }: { doc: LegalDocument }) {
  return (
    <article>
      <PageHeading eyebrow={doc.eyebrow} title={doc.title} lede={doc.lede} image="/brand/slide-centre.jpg" />
      <section className="bg-[#eef1f4] py-10 sm:py-14">
        <div className="nh-container">
          <div className="mx-auto max-w-3xl rounded-3xl bg-white p-6 shadow-xl shadow-brand-950/5 ring-1 ring-black/5 sm:p-8">
            <p className="text-xs font-semibold uppercase tracking-wide text-content-secondary">{doc.updated}</p>
            <div className="mt-6 space-y-8">
              {doc.sections.map((section) => (
                <section key={section.title}>
                  <h2 className="font-sans text-xl font-extrabold text-content">{section.title}</h2>
                  <div className="mt-3 space-y-2 text-[15px] leading-relaxed text-content-secondary">
                    {section.body.map((paragraph) => (
                      <p key={paragraph}>{paragraph}</p>
                    ))}
                  </div>
                </section>
              ))}
            </div>
          </div>
        </div>
      </section>
    </article>
  );
}

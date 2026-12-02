import type { Metadata } from "next";

import { privacyPolicy } from "@/components/legal/legal-content";
import { LegalPage } from "@/components/legal/legal-page";

type Props = { params: Promise<{ locale: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const doc = privacyPolicy(locale);
  return { title: doc.title, description: doc.lede };
}

export default async function PrivacyPage({ params }: Props) {
  const { locale } = await params;
  return <LegalPage doc={privacyPolicy(locale)} />;
}

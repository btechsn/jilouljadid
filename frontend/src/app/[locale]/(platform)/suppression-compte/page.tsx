import type { Metadata } from "next";

import { accountDeletion } from "@/components/legal/legal-content";
import { LegalPage } from "@/components/legal/legal-page";

type Props = { params: Promise<{ locale: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const doc = accountDeletion(locale);
  return { title: doc.title, description: doc.lede };
}

export default async function AccountDeletionPage({ params }: Props) {
  const { locale } = await params;
  return <LegalPage doc={accountDeletion(locale)} />;
}

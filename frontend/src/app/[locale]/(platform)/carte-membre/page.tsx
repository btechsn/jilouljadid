import type { Metadata } from "next";
import { Suspense } from "react";
import { getTranslations } from "next-intl/server";

import { MembershipCardOrderBoard } from "@/components/account/membership-card-order-board";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "cardOrder" });
  return { title: t("title") };
}

export default function MembershipCardOrderPage() {
  return (
    <Suspense fallback={null}>
      <MembershipCardOrderBoard />
    </Suspense>
  );
}

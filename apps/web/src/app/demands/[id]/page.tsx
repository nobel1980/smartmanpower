import { DemandDetailView } from "@/components/demands/DemandDetailView";

export default async function DemandDetailPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;
  return <DemandDetailView id={id} />;
}

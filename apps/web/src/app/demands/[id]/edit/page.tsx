import { DemandFormView } from "@/components/demands/DemandFormView";

export default async function EditDemandPage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;
  return <DemandFormView id={id} />;
}

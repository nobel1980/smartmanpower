import { CandidateEditView } from "@/components/candidates/CandidateEditView";

export default async function EditCandidatePage({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;
  return <CandidateEditView id={id} />;
}

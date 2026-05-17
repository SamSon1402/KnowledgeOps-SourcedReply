// app/conversations/[id]/page.tsx
//
// The conversation surface. Server Component renders the initial state;
// the ConversationView client component handles live updates and the
// new-question input.

import { ConversationView } from '@/components/ConversationView';
import { getServerToken } from '@/lib/auth-stub';

interface PageProps {
  params: Promise<{ id: string }>;
}

export default async function ConversationPage({ params }: PageProps) {
  const { id } = await params;
  const token = await getServerToken();

  return (
    <main className="mx-auto max-w-5xl px-6 py-8">
      <ConversationView conversationId={id} authToken={token} />
    </main>
  );
}

// app/layout.tsx
import type { Metadata } from 'next';
import type { ReactNode } from 'react';
import './globals.css';

export const metadata: Metadata = {
  title: 'KnowledgeOps · SourcedReply',
  description: 'RAG with verified citations',
};

export default function RootLayout({ children }: { children: ReactNode }) {
  return (
    <html lang="en">
      <body className="min-h-screen bg-[#0c0a18] text-slate-100 antialiased">
        {children}
      </body>
    </html>
  );
}

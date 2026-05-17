// lib/auth-stub.ts
import { cookies } from 'next/headers';

export async function getServerToken(): Promise<string> {
  const jar = await cookies();
  const token = jar.get('knowops_token')?.value;
  if (!token) throw new Error('Unauthenticated — wire up the real auth flow.');
  return token;
}

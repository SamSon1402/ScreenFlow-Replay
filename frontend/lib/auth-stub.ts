// lib/auth-stub.ts
//
// Stub for the example. In production this reads the Sanctum bearer
// from a httpOnly cookie via cookies() from 'next/headers' (App Router)
// or your auth provider's getServerSession.

import { cookies } from 'next/headers';

export async function getServerToken(): Promise<string> {
  const jar = await cookies();
  const token = jar.get('sf_token')?.value;
  if (!token) {
    throw new Error('Unauthenticated — wire up the real auth flow.');
  }
  return token;
}

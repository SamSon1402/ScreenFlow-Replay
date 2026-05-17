/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,

  // The Laravel API is on a separate origin in dev. We rewrite /api/* to
  // it so the browser sees same-origin cookies (Sanctum needs same-site
  // sessions to issue CSRF + tokens cleanly).
  async rewrites() {
    return [
      {
        source: '/api/:path*',
        destination: `${process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000'}/api/:path*`,
      },
    ];
  },
};

export default nextConfig;

import type { Metadata } from 'next';
import { Inter, Plus_Jakarta_Sans, Noto_Sans_Malayalam } from 'next/font/google';
import './globals.css';

const inter = Inter({ subsets: ['latin'], variable: '--font-inter' });
const jakarta = Plus_Jakarta_Sans({ subsets: ['latin'], variable: '--font-jakarta' });
const malayalam = Noto_Sans_Malayalam({ subsets: ['malayalam'], variable: '--font-malayalam', weight: ['400', '600', '700'] });

export const metadata: Metadata = {
  title: "IHYAUSSUNNA – Central Digital Management Platform",
  description:
    "Unified institutional portal of Ihyaussunna Markaz Students' Union powering AL MAHABAH, QUAF, and Globeats.",
  manifest: '/manifest.json',
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="en" className={`${inter.variable} ${jakarta.variable} ${malayalam.variable}`}>
      <body className="min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        {children}
      </body>
    </html>
  );
}

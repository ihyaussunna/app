import type { Config } from 'tailwindcss';

const config: Config = {
  darkMode: 'class',
  content: [
    './src/pages/**/*.{js,ts,jsx,tsx,mdx}',
    './src/components/**/*.{js,ts,jsx,tsx,mdx}',
    './src/app/**/*.{js,ts,jsx,tsx,mdx}',
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          navy: '#0B4C8C',
          cerulean: '#166EB4',
          azure: '#48AEE0',
          ice: '#EFF7FC',
        },
      },
      fontFamily: {
        sans: ['Inter', 'Plus Jakarta Sans', 'system-ui', 'sans-serif'],
        display: ['"Space Grotesk"', 'Plus Jakarta Sans', 'system-ui', 'sans-serif'],
        heading: ['"Space Grotesk"', 'Plus Jakarta Sans', 'system-ui', 'sans-serif'],
        malayalam: ['"Noto Sans Malayalam"', 'Manjari', 'system-ui', 'sans-serif'],
      },
    },
  },
  plugins: [],
};

export default config;

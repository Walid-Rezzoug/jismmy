/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: ['./index.html', './src/**/*.{js,jsx}'],
  theme: {
    extend: {
      colors: {
        jismy: {
          bg: 'rgb(var(--jismy-bg-rgb) / <alpha-value>)',
          surface: 'rgb(var(--jismy-surface-rgb) / <alpha-value>)',
          elevated: 'rgb(var(--jismy-elevated-rgb) / <alpha-value>)',
          border: 'rgb(var(--jismy-border-rgb) / <alpha-value>)',
          text: 'rgb(var(--jismy-text-primary-rgb) / <alpha-value>)',
          muted: 'rgb(var(--jismy-text-secondary-rgb) / <alpha-value>)',
          blue: 'rgb(var(--jismy-blue-primary-rgb) / <alpha-value>)',
          'blue-light': 'rgb(var(--jismy-blue-light-rgb) / <alpha-value>)',
          'blue-dark': 'rgb(var(--jismy-blue-dark-rgb) / <alpha-value>)',
        },
      },
      fontFamily: {
        sans: ['"Plus Jakarta Sans"', 'Inter', 'Cairo', 'system-ui', 'sans-serif'],
      },
      boxShadow: {
        'jismy-glow': 'var(--jismy-shadow-glow)',
        'jismy-glow-hover': 'var(--jismy-shadow-glow-hover)',
        'jismy-card': 'var(--jismy-shadow-card)',
      },
    },
  },
  plugins: [],
};

module.exports = {
  content: ["**/*.php"],
  safelist: [
    { pattern: /^(bg|text|border)-(brand|gray|slate|emerald|amber|red|sky)-(50|100|200|300|400|500|600|700|800|900)$/ },
    { pattern: /^(bg|text|border)-(brand|gray|slate|emerald|amber|red|sky)-(50|100|200|300|400|500|600|700|800|900)$/, variants: ['hover', 'focus'] },
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', '-apple-system', 'sans-serif'],
      },
      colors: {
        // Deep, muted government/civic green — kept close to the original brand
        // scale so no existing bg-brand-*/text-brand-* class stops working, but
        // re-tuned so brand-900 (sidebar) and brand-600/700 (primary actions)
        // read as a confident, professional civic green rather than a bright
        // "app" green.
        brand: {
          50:  '#f2f9f4',
          100: '#e0f1e5',
          200: '#c1e2ca',
          300: '#93cba4',
          400: '#5fab77',
          500: '#3d8c57',
          600: '#2c7245',
          700: '#245c39',
          800: '#1f4a30',
          900: '#173824',
          950: '#0d2216',
        },
        // Soft, slightly warm neutral surface used for page backgrounds and
        // secondary chrome, replacing the plain cold gray in places.
        surface: {
          50: '#f9faf9',
          100: '#f2f4f2',
          200: '#e6e9e6',
        },
      },
      boxShadow: {
        card: '0 1px 2px 0 rgba(15, 35, 22, 0.04), 0 1px 3px 0 rgba(15, 35, 22, 0.04)',
        'card-hover': '0 4px 12px -2px rgba(15, 35, 22, 0.08), 0 2px 4px -2px rgba(15, 35, 22, 0.04)',
        popover: '0 10px 30px -8px rgba(15, 35, 22, 0.18), 0 4px 10px -4px rgba(15, 35, 22, 0.08)',
      },
      borderRadius: {
        xl2: '1.1rem',
      },
    }
  },
  plugins: [],
};

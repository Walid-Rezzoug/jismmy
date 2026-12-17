import { createContext, useEffect, useState } from 'react';
import { translations } from '../utils/i18n';

export const LanguageContext = createContext(null);

export function LanguageProvider({ children }) {
  const [lang, setLang] = useState(() => localStorage.getItem('jismy_lang') || 'fr');

  useEffect(() => {
    localStorage.setItem('jismy_lang', lang);
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
  }, [lang]);

  const t = translations[lang] || translations.fr;

  return (
    <LanguageContext.Provider value={{ lang, setLang, isRtl: lang === 'ar', t }}>
      {children}
    </LanguageContext.Provider>
  );
}

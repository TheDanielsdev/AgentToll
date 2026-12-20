import React from 'react';
import { NAV, SITE } from '../content';

const SPY_IDS = ['how-it-works', 'see-402', 'facilitators', 'features', 'install', 'limits'];

export const Navbar: React.FC = () => {
  const [menuOpen, setMenuOpen] = React.useState(false);
  const [activeHash, setActiveHash] = React.useState<string>('');

  React.useEffect(() => {
    const updateActive = () => {
      const scrollY = window.scrollY;
      if (scrollY < 260) {
        if (activeHash !== '') {
          setActiveHash('');
          if (window.location.hash) {
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
          }
        }
        return;
      }

      let current = '';
      for (const id of SPY_IDS) {
        const el = document.getElementById(id);
        if (!el) continue;
        const top = el.getBoundingClientRect().top;
        if (top <= 160) {
          current = `#${id}`;
        }
      }

      if (current && current !== activeHash) {
        setActiveHash(current);
        if (window.location.hash !== current) {
          window.history.replaceState(null, '', current);
        }
      }
    };

    updateActive();
    window.addEventListener('scroll', updateActive, { passive: true });
    return () => window.removeEventListener('scroll', updateActive);
  }, [activeHash]);

  return (
    <header className="sticky top-0 z-40 border-b border-[var(--border)] bg-[var(--bg)]/95 backdrop-blur-sm">
      <div className="max-w-[1380px] mx-auto px-4 md:px-6">
        <div className="flex items-center justify-between h-14 border-x border-[var(--border)]">
          {/* Logo left */}
          <a
            href="#"
            className="flex items-center gap-2.5 px-4 h-full border-r border-[var(--border)] text-[var(--text)] no-underline shrink-0"
          >
            <span className="inline-flex items-center justify-center w-6 h-6 rounded-[3px] border border-[var(--amber)] text-[var(--amber)] font-mono text-[11px] font-semibold">
              402
            </span>
            <span className="font-semibold tracking-tight text-sm">{SITE.name}</span>
            <span className="hidden xl:inline-flex items-center font-mono text-[10px] px-1.5 py-0.5 rounded-[2px] border border-[var(--amber)]/40 bg-[var(--amber)]/10 text-[var(--amber)]">
              {SITE.badge}
            </span>
          </a>

          {/* Center links with vertical hairline dividers + scroll-spy */}
          <nav aria-label="Primary" className="hidden md:flex items-center h-full">
            {NAV.links.map((link) => {
              const isActive = !link.external && activeHash === link.href;
              return (
                <a
                  key={link.label}
                  href={link.href}
                  target={link.external ? '_blank' : undefined}
                  rel={link.external ? 'noreferrer' : undefined}
                  aria-current={isActive ? 'location' : undefined}
                  className={`flex items-center h-full px-5 border-r border-[var(--border)] text-sm transition-colors no-underline ${
                    isActive
                      ? 'text-[var(--amber)] bg-[var(--panel)]/80'
                      : 'text-[var(--muted)] hover:text-[var(--text)]'
                  }`}
                >
                  {link.label}
                </a>
              );
            })}
          </nav>

          {/* Right actions */}
          <div className="hidden md:flex items-center gap-2.5 px-4 h-full border-l border-[var(--border)]">
            <a
              href={NAV.docsCta.href}
              className="px-3.5 py-1.5 text-xs font-medium border border-[var(--border-strong)] text-[var(--text)] hover:border-[var(--text)] rounded-[3px] transition-colors no-underline"
            >
              {NAV.docsCta.label}
            </a>
            <a
              href={NAV.primaryCta.href}
              className="inline-flex items-center gap-2 pl-1.5 pr-3.5 py-1.5 text-xs font-semibold bg-[var(--amber)] text-[#141416] hover:bg-[#ffbe47] rounded-[3px] transition-colors no-underline"
            >
              <span className="inline-flex items-center justify-center w-4 h-4 rounded-[2px] bg-[#141416] text-[var(--amber)] font-mono text-[10px]">
                +
              </span>
              {NAV.primaryCta.label}
            </a>
          </div>

          {/* Mobile menu toggle */}
          <button
            type="button"
            className="md:hidden px-4 h-full border-l border-[var(--border)] font-mono text-xs text-[var(--text)] cursor-pointer"
            aria-expanded={menuOpen}
            aria-controls="mobile-nav"
            onClick={() => setMenuOpen((o) => !o)}
          >
            {menuOpen ? 'close' : 'menu'}
          </button>
        </div>

        {/* Mobile dropdown */}
        {menuOpen && (
          <nav
            id="mobile-nav"
            aria-label="Mobile"
            className="md:hidden border-x border-t border-[var(--border)] bg-[var(--panel)] px-4 py-3 flex flex-col gap-2"
          >
            {NAV.links.map((link) => (
              <a
                key={link.label}
                href={link.href}
                target={link.external ? '_blank' : undefined}
                rel={link.external ? 'noreferrer' : undefined}
                onClick={() => setMenuOpen(false)}
                className={`py-1.5 text-sm no-underline ${
                  !link.external && activeHash === link.href
                    ? 'text-[var(--amber)]'
                    : 'text-[var(--muted)] hover:text-[var(--text)]'
                }`}
              >
                {link.label}
              </a>
            ))}
            <div className="flex items-center gap-2 pt-2 border-t border-[var(--border)]">
              <a
                href={NAV.docsCta.href}
                onClick={() => setMenuOpen(false)}
                className="px-3 py-1.5 text-xs border border-[var(--border-strong)] text-[var(--text)] rounded-[3px] no-underline"
              >
                {NAV.docsCta.label}
              </a>
              <a
                href={NAV.primaryCta.href}
                onClick={() => setMenuOpen(false)}
                className="px-3 py-1.5 text-xs font-semibold bg-[var(--amber)] text-[#141416] rounded-[3px] no-underline"
              >
                {NAV.primaryCta.label}
              </a>
            </div>
          </nav>
        )}
      </div>
    </header>
  );
};

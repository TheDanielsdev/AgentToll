import React from 'react';
import { HERO, SITE } from '../content';
import { HeroDiagram } from './HeroDiagram';
import { CropMarks } from './Icons';

export const Hero: React.FC = () => {
  const [visibleLines, setVisibleLines] = React.useState<number>(HERO.liveSnippet.length);

  React.useEffect(() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced) {
      setVisibleLines(HERO.liveSnippet.length);
      return;
    }
    setVisibleLines(1);
    const id = window.setInterval(() => {
      setVisibleLines((n) => {
        if (n >= HERO.liveSnippet.length) {
          window.clearInterval(id);
          return n;
        }
        return n + 1;
      });
    }, 150);
    return () => window.clearInterval(id);
  }, []);

  const codePanel = (
    <div
      data-avoid="code-panel"
      className="border border-[var(--border-strong)] bg-[#121214]/95 rounded-[3px] p-3 font-mono text-[10.5px] leading-[1.45] overflow-x-auto max-w-full lg:max-w-[340px]"
    >
      <div className="flex items-center justify-between gap-3 pb-1.5 mb-1.5 border-b border-[var(--border)]">
        <span className="text-[9.5px] text-[var(--dim)] tracking-wider uppercase">http 402 challenge</span>
        <span className="inline-flex items-center gap-1.5 text-[9.5px] text-[var(--amber)] border border-[var(--amber)]/40 bg-[var(--amber)]/10 px-1.5 py-0.5 rounded-[2px]">
          <span className="w-1.5 h-1.5 rounded-full bg-[var(--amber)]" aria-hidden="true" />
          live
        </span>
      </div>
      <pre className="m-0 whitespace-pre">
        {HERO.liveSnippet.map((line, i) => {
          const hiddenCls = i >= visibleLines ? 'opacity-0' : 'opacity-100';
          if (line.kind === 'cmd') {
            return (
              <div key={i} className={`text-[#f2f2f2] transition-opacity duration-150 ${hiddenCls}`}>
                {line.text}
              </div>
            );
          }
          if (line.kind === 'status') {
            return (
              <div key={i} className={`text-[var(--amber)] font-medium mt-0.5 transition-opacity duration-150 ${hiddenCls}`}>
                {line.text}
              </div>
            );
          }
          return (
            <div key={i} className={`transition-opacity duration-150 ${hiddenCls}`}>
              <span className="text-[var(--code-key)]">{line.key}:</span>{' '}
              <span className="text-[var(--code-val)]">{line.val}</span>
            </div>
          );
        })}
      </pre>
    </div>
  );

  const textBlock = (isDesktop: boolean) => (
    <div
      data-textzone={isDesktop ? 'desktop' : 'mobile'}
      className={isDesktop ? 'max-w-[460px] 2xl:max-w-[500px] text-left' : 'text-left'}
    >
      <p className="inline-flex items-center gap-1.5 font-mono text-[10.5px] px-2 py-0.5 mb-1.5 rounded-[2px] border border-[var(--amber)]/40 bg-[var(--amber)]/10 text-[var(--amber)]">
        <span className="w-1.5 h-1.5 rounded-full bg-[var(--amber)]" aria-hidden="true" />
        {HERO.badge}
      </p>
      <h1
        className="font-semibold tracking-[-0.035em] leading-[1.06] text-[var(--text)] m-0"
        style={{ fontSize: 'clamp(1.7rem, 3vw, 2.7rem)' }}
      >
        {HERO.headline}
      </h1>
      <p className="text-sm lg:text-[15px] text-[var(--muted)] mt-2 leading-snug max-w-[480px] mb-0">
        {HERO.subtext}
      </p>
      <div className="flex flex-wrap items-center gap-2.5 mt-3">
        <a
          href={HERO.primaryCta.href}
          className="inline-flex items-center gap-2 pl-1.5 pr-4 py-2 text-xs lg:text-sm font-semibold bg-[var(--amber)] text-[#141416] hover:bg-[#ffbe47] rounded-[3px] transition-colors no-underline"
        >
          <span className="inline-flex items-center justify-center w-5 h-5 rounded-[2px] bg-[#141416] text-[var(--amber)] font-mono text-[11px]">
            +
          </span>
          {HERO.primaryCta.label}
        </a>
        <a
          href={HERO.secondaryCta.href}
          className="px-4 py-2 text-xs lg:text-sm font-medium border border-[var(--border-strong)] text-[var(--text)] hover:border-[var(--text)] rounded-[3px] transition-colors no-underline"
        >
          {HERO.secondaryCta.label}
        </a>
      </div>
      <p className="font-mono text-[11px] text-[var(--dim)] mt-2.5 mb-0">{HERO.meta}</p>
    </div>
  );

  return (
    <section aria-label="Hero" className="max-w-[1380px] mx-auto px-4 md:px-6 pt-3 pb-0">
      <div className="crop-frame overflow-hidden">
        <CropMarks />

        {/* Below 1024px: stack vertically — diagram, then headline/CTAs, then code panel */}
        <div className="lg:hidden p-4 sm:p-6 flex flex-col gap-5">
          <div className="border border-[var(--border)] bg-[#141416] rounded-[3px] aspect-[3/2] w-full overflow-hidden">
            <HeroDiagram />
          </div>
          {textBlock(false)}
          {codePanel}
        </div>

        {/* Desktop (>= 1024px): single relative container calc(100vh - 76px), min 600px */}
        <div
          className="hidden lg:block relative w-full overflow-hidden"
          style={{ height: 'calc(100vh - 76px)', minHeight: '600px' }}
        >
          <div className="absolute inset-0">
            <HeroDiagram />
          </div>

          <div className="absolute top-4 left-4 z-10">{codePanel}</div>
          <div className="absolute bottom-3.5 right-6 z-10">{textBlock(true)}</div>
        </div>
      </div>

      <div className="border-x border-b border-[var(--border)] bg-[var(--bg)] px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 font-mono text-[11px] text-[var(--muted)]">
        <span className="inline-flex items-center gap-2">
          <span className="w-1.5 h-1.5 rounded-full bg-[var(--mint)]" aria-hidden="true" />
          {HERO.testnetNotice}
        </span>
        <span className="text-[var(--amber)]">// eip155:84532 · {SITE.version}</span>
      </div>
    </section>
  );
};

import React from 'react';
import {
  CODE_SHOWCASE,
  FACILITATORS,
  FEATURES,
  FINAL_CTA,
  FOOTER,
  HOW_IT_WORKS,
  INSTALL,
  LIMITS_AND_ROADMAP,
  PROOF_STRIP,
  SITE,
  TWO_SIDES,
} from '../content';
import { CodeBlock } from './CodeBlock';
import { CopyButton, CropMarks, LineIcon } from './Icons';

const SectionHeader: React.FC<{ eyebrow: string; title: string; subtitle?: string }> = ({
  eyebrow,
  title,
  subtitle,
}) => (
  <div className="mb-8">
    <p className="font-mono text-xs text-[var(--amber)] tracking-wide mb-2">{eyebrow}</p>
    <h2 className="text-2xl md:text-3xl font-semibold tracking-[-0.025em] text-[var(--text)] m-0">
      {title}
    </h2>
    {subtitle && (
      <p className="text-sm md:text-[15px] text-[var(--muted)] mt-2.5 max-w-2xl leading-relaxed">
        {subtitle}
      </p>
    )}
  </div>
);

/* 0. Proof strip */
export const ProofStripSection: React.FC = () => (
  <section aria-label="On-chain proof" className="max-w-[1380px] mx-auto px-4 md:px-6 pt-8">
    <div className="crop-frame p-5 md:p-6">
      <CropMarks />
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-2 mb-4">
        <p className="font-mono text-xs text-[var(--amber)] m-0">{PROOF_STRIP.eyebrow}</p>
        <p className="text-sm font-medium text-[var(--text)] m-0">{PROOF_STRIP.title}</p>
      </div>
      <div className="grid grid-cols-1 md:grid-cols-3 border border-[var(--border)] bg-[var(--bg)]">
        {PROOF_STRIP.items.map((item, idx) => (
          <a
            key={item.tx}
            href={`${PROOF_STRIP.explorerBase}${item.tx}`}
            target="_blank"
            rel="noreferrer"
            className={`p-4 flex flex-col gap-1.5 no-underline hover:bg-[var(--panel-elevated)]/70 transition-colors ${
              idx < PROOF_STRIP.items.length - 1 ? 'border-b md:border-b-0 md:border-r border-[var(--border)]' : ''
            }`}
          >
            <div className="flex items-center justify-between gap-2">
              <span className="text-sm font-semibold text-[var(--text)]">{item.facilitator}</span>
              <span className="font-mono text-[10px] px-1.5 py-0.5 border border-[var(--mint)]/40 bg-[var(--mint)]/10 text-[var(--mint)] rounded-[2px]">
                settled
              </span>
            </div>
            <span className="font-mono text-[11px] text-[var(--muted)]">{item.network}</span>
            <span className="font-mono text-[11px] text-[var(--amber)] truncate">
              {item.tx.slice(0, 14)}…{item.tx.slice(-10)} -&gt;
            </span>
          </a>
        ))}
      </div>
    </div>
  </section>
);

/* 1. How it works */
export const HowItWorksSection: React.FC = () => {
  const [activeStep, setActiveStep] = React.useState(0);

  React.useEffect(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      return;
    }
    const id = window.setInterval(() => {
      setActiveStep((s) => (s + 1) % HOW_IT_WORKS.steps.length);
    }, 2600);
    return () => window.clearInterval(id);
  }, []);

  return (
    <section id="how-it-works" className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
      <div className="crop-frame p-6 md:p-10">
        <CropMarks />
        <SectionHeader eyebrow={HOW_IT_WORKS.eyebrow} title={HOW_IT_WORKS.title} />

        <div className="grid grid-cols-1 md:grid-cols-3 border border-[var(--border)] bg-[var(--bg)]">
          {HOW_IT_WORKS.steps.map((step, idx) => {
            const active = idx === activeStep;
            return (
              <div
                key={step.num}
                className={`p-6 border-b md:border-b-0 md:border-r last:border-b-0 last:border-r-0 border-[var(--border)] transition-colors ${
                  active ? 'bg-[#1f1c16]/70' : ''
                }`}
              >
                <div className="flex items-center justify-between mb-4">
                  <span
                    className={`font-mono text-xs px-2 py-0.5 rounded-[2px] border ${
                      active
                        ? 'border-[var(--amber)] text-[var(--amber)] bg-[var(--amber)]/10'
                        : 'border-[var(--border)] text-[var(--muted)]'
                    }`}
                  >
                    {step.num} · // {step.tag}
                  </span>
                  <span
                    className={`w-2 h-2 rounded-full ${
                      active ? 'bg-[var(--amber)] shadow-[0_0_8px_var(--amber)]' : 'bg-[var(--border-strong)]'
                    }`}
                    aria-hidden="true"
                  />
                </div>
                <h3 className="text-base font-semibold text-[var(--text)] mb-2">{step.title}</h3>
                <p className="text-sm text-[var(--muted)] leading-relaxed m-0">{step.body}</p>
              </div>
            );
          })}
        </div>

        <p className="font-mono text-xs text-[var(--muted)] mt-5 mb-0 border-l-2 border-[var(--mint)] pl-3">
          {HOW_IT_WORKS.note}
        </p>
      </div>
    </section>
  );
};

/* 2. See the 402 for yourself */
export const CodeShowcaseSection: React.FC = () => {
  const [tabId, setTabId] = React.useState(CODE_SHOWCASE.tabs[1].id);
  const active = CODE_SHOWCASE.tabs.find((t) => t.id === tabId) ?? CODE_SHOWCASE.tabs[0];

  return (
    <section id="see-402" className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
      <div className="crop-frame p-6 md:p-10">
        <CropMarks />
        <SectionHeader
          eyebrow={CODE_SHOWCASE.eyebrow}
          title={CODE_SHOWCASE.title}
          subtitle={CODE_SHOWCASE.subtitle}
        />

        <div className="border border-[var(--border)] bg-[var(--bg)]">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] px-3 py-2">
            <div role="tablist" aria-label="HTTP 402 examples" className="flex flex-wrap items-center gap-1">
              {CODE_SHOWCASE.tabs.map((tab) => {
                const selected = tab.id === active.id;
                return (
                  <button
                    key={tab.id}
                    type="button"
                    role="tab"
                    aria-selected={selected}
                    onClick={() => setTabId(tab.id)}
                    className={`font-mono text-xs px-3 py-1.5 rounded-[3px] transition-colors cursor-pointer ${
                      selected
                        ? 'bg-[var(--panel-elevated)] text-[var(--amber)] border border-[var(--amber)]/50'
                        : 'text-[var(--muted)] hover:text-[var(--text)] border border-transparent'
                    }`}
                  >
                    {tab.label}
                  </button>
                );
              })}
            </div>
            <CopyButton text={active.code} label={active.label} />
          </div>

          {/* Grid stack keeps container height equal to tallest tab -> zero layout shift */}
          <div className="grid p-3 md:p-4">
            {CODE_SHOWCASE.tabs.map((tab) => {
              const selected = tab.id === active.id;
              return (
                <div
                  key={tab.id}
                  role="tabpanel"
                  aria-hidden={!selected}
                  className={`col-start-1 row-start-1 min-w-0 ${
                    selected ? 'visible' : 'invisible pointer-events-none select-none'
                  }`}
                >
                  <CodeBlock code={tab.code} wrap />
                </div>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );
};

/* 2b. Facilitators */
export const FacilitatorsSection: React.FC = () => (
  <section id="facilitators" className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
    <div className="crop-frame p-6 md:p-10">
      <CropMarks />
      <SectionHeader
        eyebrow={FACILITATORS.eyebrow}
        title={FACILITATORS.title}
        subtitle={FACILITATORS.note}
      />
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 border-t border-l border-[var(--border)] bg-[var(--bg)]">
        {FACILITATORS.items.map((item) => {
          const badgeCls =
            item.tone === 'mint'
              ? 'border-[var(--mint)]/40 bg-[var(--mint)]/10 text-[var(--mint)]'
              : item.tone === 'amber'
                ? 'border-[var(--amber)]/40 bg-[var(--amber)]/10 text-[var(--amber)]'
                : 'border-[var(--border-strong)] bg-[var(--panel)] text-[var(--muted)]';
          return (
            <div key={item.name} className="p-5 border-r border-b border-[var(--border)] flex flex-col gap-2.5">
              <h3 className="text-sm font-semibold text-[var(--text)] m-0">{item.name}</h3>
              <span className={`self-start font-mono text-[10px] px-2 py-0.5 border rounded-[2px] ${badgeCls}`}>
                {item.status}
              </span>
              <p className="text-xs text-[var(--muted)] leading-relaxed m-0">{item.detail}</p>
            </div>
          );
        })}
      </div>
    </div>
  </section>
);

/* 3. Features (bento grid, 9 cards) */
export const FeaturesSection: React.FC = () => (
  <section id="features" className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
    <div className="crop-frame p-6 md:p-10">
      <CropMarks />
      <SectionHeader eyebrow={FEATURES.eyebrow} title={FEATURES.title} />

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 border-t border-l border-[var(--border)]">
        {FEATURES.items.map((item) => (
          <div
            key={item.tag}
            className="p-6 border-r border-b border-[var(--border)] bg-[var(--bg)]/60 hover:bg-[var(--panel-elevated)]/70 transition-colors"
          >
            <div className="flex items-center justify-between mb-4">
              <span className="font-mono text-[11px] text-[var(--muted)]">// {item.tag}</span>
              <span className={item.icon === 'check' ? 'text-[var(--mint)]' : 'text-[var(--amber)]'}>
                <LineIcon name={item.icon} />
              </span>
            </div>
            <h3 className="text-base font-semibold text-[var(--text)] mb-2">{item.title}</h3>
            <p className="text-sm text-[var(--muted)] leading-relaxed m-0">{item.body}</p>
          </div>
        ))}
      </div>
    </div>
  </section>
);

/* 4. Built for both sides */
export const TwoSidesSection: React.FC = () => (
  <section className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
    <div className="crop-frame p-6 md:p-10">
      <CropMarks />
      <SectionHeader eyebrow={TWO_SIDES.eyebrow} title={TWO_SIDES.title} />

      <div className="grid grid-cols-1 lg:grid-cols-2 border border-[var(--border)]">
        {[TWO_SIDES.publishers, TWO_SIDES.developers].map((col, idx) => (
          <div
            key={col.tag}
            className={`min-w-0 p-6 md:p-8 bg-[var(--bg)] flex flex-col justify-between ${
              idx === 0 ? 'border-b lg:border-b-0 lg:border-r border-[var(--border)]' : ''
            }`}
          >
            <div>
              <p className="font-mono text-[11px] text-[var(--amber)] mb-2">// {col.tag}</p>
              <h3 className="text-xl font-semibold text-[var(--text)] mb-4">{col.title}</h3>
              <ol className="list-none p-0 m-0 space-y-2.5 text-sm text-[var(--muted)] leading-relaxed mb-6">
                {col.steps.map((s, sIdx) => (
                  <li key={s} className="flex items-start gap-2.5">
                    <span className="font-mono text-[11px] px-1.5 py-0.5 border border-[var(--border-strong)] bg-[var(--panel)] text-[var(--amber)] rounded-[2px] shrink-0">
                      0{sIdx + 1}
                    </span>
                    <span>{s}</span>
                  </li>
                ))}
              </ol>
            </div>
            <CodeBlock code={col.snippet} title={col.snippetTitle} copyLabel={col.snippetTitle} wrap />
          </div>
        ))}
      </div>
    </div>
  </section>
);

/* 5. Install */
export const QuickStartSection: React.FC = () => {
  const [tabId, setTabId] = React.useState(INSTALL.tabs[0].id);
  const active = INSTALL.tabs.find((t) => t.id === tabId) ?? INSTALL.tabs[0];

  return (
    <section id="install" className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
      <div className="crop-frame p-6 md:p-10">
        <CropMarks />
        <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-4 mb-8">
          <SectionHeader eyebrow={INSTALL.eyebrow} title={INSTALL.title} />
          <div className="flex flex-wrap items-center gap-2.5 shrink-0">
            <a
              href={SITE.releaseZipUrl}
              target="_blank"
              rel="noreferrer"
              className="inline-flex items-center gap-2 pl-2 pr-4 py-2 text-xs font-semibold bg-[var(--amber)] text-[#141416] hover:bg-[#ffbe47] rounded-[3px] transition-colors no-underline"
            >
              <span className="inline-flex items-center justify-center w-4 h-4 rounded-[2px] bg-[#141416] text-[var(--amber)] font-mono text-[10px]">
                +
              </span>
              Download zip ({SITE.version})
            </a>
            <a
              href={SITE.releaseUrl}
              target="_blank"
              rel="noreferrer"
              className="px-3.5 py-2 text-xs font-medium border border-[var(--border-strong)] text-[var(--text)] hover:border-[var(--text)] rounded-[3px] transition-colors no-underline"
            >
              Release notes
            </a>
            <a
              href={SITE.githubUrl}
              target="_blank"
              rel="noreferrer"
              className="font-mono text-xs text-[var(--amber)] hover:underline px-2 py-2 no-underline"
            >
              GitHub -&gt;
            </a>
          </div>
        </div>

        <p className="font-mono text-xs text-[var(--amber)] border-l-2 border-[var(--amber)] pl-3 mb-5">
          {INSTALL.assetNote}
        </p>

        <ol className="list-none p-0 m-0 grid grid-cols-1 md:grid-cols-3 border border-[var(--border)] bg-[var(--bg)] mb-6">
          {INSTALL.steps.map((s, sIdx) => (
            <li
              key={s}
              className={`p-4 flex items-start gap-2.5 text-sm text-[var(--muted)] ${
                sIdx < INSTALL.steps.length - 1 ? 'border-b md:border-b-0 md:border-r border-[var(--border)]' : ''
              }`}
            >
              <span className="font-mono text-[11px] px-1.5 py-0.5 border border-[var(--border-strong)] bg-[var(--panel)] text-[var(--amber)] rounded-[2px] shrink-0">
                0{sIdx + 1}
              </span>
              <span>{s}</span>
            </li>
          ))}
        </ol>

        <div className="border border-[var(--border)] bg-[var(--bg)]">
          <div className="flex items-center justify-between border-b border-[var(--border)] px-3 py-2">
            <div role="tablist" aria-label="Install methods" className="flex items-center gap-1">
              {INSTALL.tabs.map((tab) => {
                const selected = tab.id === active.id;
                return (
                  <button
                    key={tab.id}
                    type="button"
                    role="tab"
                    aria-selected={selected}
                    onClick={() => setTabId(tab.id)}
                    className={`font-mono text-xs px-3 py-1.5 rounded-[3px] transition-colors cursor-pointer ${
                      selected
                        ? 'bg-[var(--panel-elevated)] text-[var(--amber)] border border-[var(--amber)]/50'
                        : 'text-[var(--muted)] hover:text-[var(--text)] border border-transparent'
                    }`}
                  >
                    {tab.label}
                  </button>
                );
              })}
            </div>
            <CopyButton text={active.code} label={`${active.label} commands`} />
          </div>

          <div className="grid p-5 md:p-6">
            {INSTALL.tabs.map((tab) => {
              const selected = tab.id === active.id;
              return (
                <div
                  key={tab.id}
                  role="tabpanel"
                  aria-hidden={!selected}
                  className={`col-start-1 row-start-1 min-w-0 ${
                    selected ? 'visible' : 'invisible pointer-events-none select-none'
                  }`}
                >
                  <CodeBlock code={tab.code} wrap />
                </div>
              );
            })}
          </div>
        </div>
      </div>
    </section>
  );
};

/* 6. What it is today (Works today / Coming next / Known limits) */
export const LimitsSection: React.FC = () => (
  <section id="limits" className="max-w-[1380px] mx-auto px-4 md:px-6 section-band">
    <div className="crop-frame p-6 md:p-10">
      <CropMarks />
      <SectionHeader
        eyebrow={LIMITS_AND_ROADMAP.eyebrow}
        title={LIMITS_AND_ROADMAP.title}
        subtitle={LIMITS_AND_ROADMAP.intro}
      />

      <div className="grid grid-cols-1 lg:grid-cols-3 border border-[var(--border)] bg-[var(--bg)]">
        <div className="p-6 border-b lg:border-b-0 lg:border-r border-[var(--border)]">
          <h3 className="font-mono text-xs uppercase tracking-wider text-[var(--mint)] mb-4">
            // {LIMITS_AND_ROADMAP.worksTitle}
          </h3>
          <ul className="pl-4 m-0 space-y-2.5 text-sm text-[var(--muted)] leading-relaxed">
            {LIMITS_AND_ROADMAP.works.map((item) => (
              <li key={item}>{item}</li>
            ))}
          </ul>
        </div>
        <div className="p-6 border-b lg:border-b-0 lg:border-r border-[var(--border)]">
          <h3 className="font-mono text-xs uppercase tracking-wider text-[var(--amber)] mb-4">
            // {LIMITS_AND_ROADMAP.comingTitle}
          </h3>
          <ul className="pl-4 m-0 space-y-2.5 text-sm text-[var(--muted)] leading-relaxed">
            {LIMITS_AND_ROADMAP.coming.map((item) => (
              <li key={item}>{item}</li>
            ))}
          </ul>
        </div>
        <div className="p-6">
          <h3 className="font-mono text-xs uppercase tracking-wider text-[var(--text)] mb-4">
            // {LIMITS_AND_ROADMAP.limitsTitle}
          </h3>
          <ul className="pl-4 m-0 space-y-2.5 text-sm text-[var(--muted)] leading-relaxed">
            {LIMITS_AND_ROADMAP.limits.map((item) => (
              <li key={item}>{item}</li>
            ))}
          </ul>
        </div>
      </div>
    </div>
  </section>
);

/* 7. Final CTA band (full-width framed panel with crop-marks + install path) */
export const FinalCtaSection: React.FC = () => (
  <section
    className="max-w-[1380px] mx-auto px-4 md:px-6 section-band"
    style={{ paddingBottom: 'clamp(72px, 9vw, 112px)' }}
  >
    <div className="crop-frame p-8 md:p-12">
      <CropMarks />
      <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-8">
        <div>
          <p className="font-mono text-xs text-[var(--amber)] mb-2">{FINAL_CTA.eyebrow}</p>
          <h2 className="text-2xl md:text-3xl font-semibold tracking-[-0.025em] text-[var(--text)] m-0">
            {FINAL_CTA.title}
          </h2>
          <p className="text-sm text-[var(--muted)] mt-2.5 mb-4 max-w-xl">{FINAL_CTA.subtitle}</p>
          <p className="inline-block font-mono text-xs px-3 py-1.5 border border-[var(--border)] bg-[var(--bg)] text-[var(--mint)] rounded-[3px] m-0">
            {FINAL_CTA.installPath}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-3 shrink-0">
          <a
            href={FINAL_CTA.primaryCta.href}
            target={FINAL_CTA.primaryCta.external ? '_blank' : undefined}
            rel={FINAL_CTA.primaryCta.external ? 'noreferrer' : undefined}
            className="inline-flex items-center gap-2 pl-2 pr-4 py-2.5 text-sm font-semibold bg-[var(--amber)] text-[#141416] hover:bg-[#ffbe47] rounded-[3px] transition-colors no-underline"
          >
            <span className="inline-flex items-center justify-center w-5 h-5 rounded-[2px] bg-[#141416] text-[var(--amber)] font-mono text-xs">
              +
            </span>
            {FINAL_CTA.primaryCta.label}
          </a>
          <a
            href={FINAL_CTA.secondaryCta.href}
            target={FINAL_CTA.secondaryCta.external ? '_blank' : undefined}
            rel={FINAL_CTA.secondaryCta.external ? 'noreferrer' : undefined}
            className="px-4 py-2.5 text-sm font-medium border border-[var(--border-strong)] text-[var(--text)] hover:border-[var(--text)] rounded-[3px] transition-colors no-underline"
          >
            {FINAL_CTA.secondaryCta.label}
          </a>
          <a
            href={SITE.githubUrl}
            target="_blank"
            rel="noreferrer"
            className="font-mono text-xs text-[var(--amber)] hover:underline px-2 py-2 no-underline"
          >
            {FINAL_CTA.githubLabel} -&gt;
          </a>
        </div>
      </div>
    </div>
  </section>
);

/* 8. Footer (3 columns: Product, Resources, Project + license line) */
export const Footer: React.FC = () => (
  <footer className="max-w-[1380px] mx-auto px-4 md:px-6 pb-10">
    <div className="border border-[var(--border)] bg-[var(--panel)]">
      <div className="grid grid-cols-1 md:grid-cols-4 border-b border-[var(--border)]">
        <div className="p-6 border-b md:border-b-0 md:border-r border-[var(--border)]">
          <div className="flex items-center gap-2.5 mb-3">
            <span className="inline-flex items-center justify-center w-6 h-6 rounded-[3px] border border-[var(--amber)] text-[var(--amber)] font-mono text-[11px] font-semibold">
              402
            </span>
            <span className="text-sm font-semibold text-[var(--text)]">{SITE.name}</span>
          </div>
          <p className="font-mono text-xs text-[var(--muted)] m-0 leading-relaxed">{FOOTER.tagline}</p>
        </div>

        {FOOTER.columns.map((col, idx) => (
          <div
            key={col.heading}
            className={`p-6 border-b md:border-b-0 border-[var(--border)] ${
              idx < FOOTER.columns.length - 1 ? 'md:border-r' : ''
            }`}
          >
            <p className="font-mono text-[11px] text-[var(--amber)] m-0 mb-3">{col.heading}</p>
            <ul className="list-none p-0 m-0 space-y-2">
              {col.links.map((link) => {
                const isExt = 'external' in link && link.external;
                return (
                  <li key={link.label}>
                    <a
                      href={link.href}
                      target={isExt ? '_blank' : undefined}
                      rel={isExt ? 'noreferrer' : undefined}
                      className="text-sm text-[var(--muted)] hover:text-[var(--text)] no-underline transition-colors"
                    >
                      {link.label}
                    </a>
                  </li>
                );
              })}
            </ul>
          </div>
        ))}
      </div>

      <div className="px-6 py-3.5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 font-mono text-xs text-[var(--muted)]">
        <span>{SITE.name} · {SITE.version}</span>
        <span>License: {FOOTER.license}</span>
      </div>
    </div>
  </footer>
);

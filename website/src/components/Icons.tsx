import React from 'react';

export const LineIcon: React.FC<{ name: string; className?: string }> = ({
  name,
  className = 'w-4 h-4',
}) => {
  const props = {
    viewBox: '0 0 16 16',
    fill: 'none',
    stroke: 'currentColor',
    strokeWidth: 1.25,
    strokeLinecap: 'round' as const,
    strokeLinejoin: 'round' as const,
    className,
    'aria-hidden': true,
  };

  switch (name) {
    case 'rail':
      return (
        <svg {...props}>
          <path d="M2 5h12M2 11h12M5 3v10M11 3v10" />
        </svg>
      );
    case 'key':
      return (
        <svg {...props}>
          <circle cx="5.5" cy="8" r="2.5" />
          <path d="M8 8h6M12 8v2.5M14 8v2" />
        </svg>
      );
    case 'sliders':
      return (
        <svg {...props}>
          <path d="M2 4h12M2 8h12M2 12h12" />
          <circle cx="5" cy="4" r="1.2" fill="var(--panel)" />
          <circle cx="11" cy="8" r="1.2" fill="var(--panel)" />
          <circle cx="7" cy="12" r="1.2" fill="var(--panel)" />
        </svg>
      );
    case 'code':
      return (
        <svg {...props}>
          <path d="M5.5 4.5L2 8l3.5 3.5M10.5 4.5L14 8l-3.5 3.5M9 3.5l-2 9" />
        </svg>
      );
    case 'globe':
      return (
        <svg {...props}>
          <circle cx="8" cy="8" r="5.5" />
          <ellipse cx="8" cy="8" rx="2.5" ry="5.5" />
          <path d="M2.5 8h11" />
        </svg>
      );
    case 'shield':
      return (
        <svg {...props}>
          <path d="M8 2l5 2v4c0 3.2-2.1 5.2-5 6-2.9-.8-5-2.8-5-6V4l5-2z" />
        </svg>
      );
    case 'table':
      return (
        <svg {...props}>
          <rect x="2" y="3" width="12" height="10" rx="1" />
          <path d="M2 6.5h12M6.5 6.5V13" />
        </svg>
      );
    case 'terminal':
      return (
        <svg {...props}>
          <rect x="2" y="3" width="12" height="10" rx="1" />
          <path d="M4.5 6.5L6.5 8 4.5 9.5M8 9.5h3.5" />
        </svg>
      );
    case 'check':
    default:
      return (
        <svg {...props}>
          <rect x="2.5" y="2.5" width="11" height="11" rx="1.5" />
          <path d="M5.2 8.2l2 2 3.8-4" />
        </svg>
      );
  }
};

export const CopyButton: React.FC<{ text: string; label?: string }> = ({
  text,
  label = 'Copy',
}) => {
  const [copied, setCopied] = React.useState(false);

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1800);
    } catch {
      setCopied(false);
    }
  };

  return (
    <button
      type="button"
      onClick={handleCopy}
      className={`font-mono text-xs px-2.5 py-1 border rounded-[3px] transition-colors cursor-pointer ${
        copied
          ? 'border-[var(--mint)]/60 bg-[var(--bg)] text-[var(--mint)]'
          : 'border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] hover:text-[var(--text)] hover:border-[var(--border-strong)]'
      }`}
      aria-label={copied ? 'Copied to clipboard' : `Copy ${label}`}
    >
      {copied ? 'copied' : 'copy'}
    </button>
  );
};

export const CropMarks: React.FC = () => (
  <>
    <span className="crop-mark crop-mark-tl" aria-hidden="true" />
    <span className="crop-mark crop-mark-tr" aria-hidden="true" />
    <span className="crop-mark crop-mark-bl" aria-hidden="true" />
    <span className="crop-mark crop-mark-br" aria-hidden="true" />
  </>
);

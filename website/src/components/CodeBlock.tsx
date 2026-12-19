import React from 'react';
import { CopyButton } from './Icons';

function renderHighlightedLine(line: string): React.ReactNode {
  const trimmed = line.trim();
  if (trimmed === '') {
    return ' ';
  }

  // Comments (# or //)
  if (trimmed.startsWith('#') || trimmed.startsWith('//')) {
    return <span className="text-[var(--muted)]">{line}</span>;
  }

  // HTTP status line
  if (/^HTTP\/\d\.\d\s+/.test(trimmed)) {
    const isOk = /\s200\s/.test(trimmed);
    return (
      <span className={isOk ? 'text-[var(--mint)] font-medium' : 'text-[var(--amber)] font-medium'}>
        {line}
      </span>
    );
  }

  // HTTP request line (GET / POST)
  if (/^(GET|POST|PUT|DELETE|HEAD)\s+/.test(trimmed)) {
    const parts = line.match(/^(\s*)(GET|POST|PUT|DELETE|HEAD)(\s+)(.+)$/);
    if (parts) {
      return (
        <>
          {parts[1]}
          <span className="text-[var(--amber)] font-medium">{parts[2]}</span>
          {parts[3]}
          <span className="text-[var(--mint)]">{parts[4]}</span>
        </>
      );
    }
  }

  // HTTP header: Key: Value
  const headerMatch = line.match(/^([A-Za-z][A-Za-z0-9-]+):(\s*)(.+)$/);
  if (headerMatch) {
    return (
      <>
        <span className="text-[var(--amber)]">{headerMatch[1]}:</span>
        {headerMatch[2]}
        <span className="text-[var(--mint)]">{headerMatch[3]}</span>
      </>
    );
  }

  // JSON key-value: "key": value
  const jsonMatch = line.match(/^(\s*)"([^"]+)":(\s*)(.+)$/);
  if (jsonMatch) {
    return (
      <>
        {jsonMatch[1]}
        <span className="text-[var(--amber)]">"{jsonMatch[2]}"</span>:{jsonMatch[3]}
        <span className="text-[var(--mint)]">{jsonMatch[4]}</span>
      </>
    );
  }

  // Shell / Python commands
  const cmdMatch = line.match(/^(\s*(?:\$\s*)?)(curl|pip|python|docker|requests\.\w+)(.*)$/);
  if (cmdMatch) {
    return (
      <>
        <span className="text-[var(--amber)]">{cmdMatch[1]}{cmdMatch[2]}</span>
        <span className="text-[var(--text)]">{cmdMatch[3]}</span>
      </>
    );
  }

  return <span className="text-[var(--text)]">{line}</span>;
}

export const CodeBlock: React.FC<{
  code: string;
  title?: string;
  copyLabel?: string;
  wrap?: boolean;
}> = ({ code, title, copyLabel = 'code', wrap = true }) => {
  const lines = code.split('\n');

  return (
    <div className="min-w-0 border border-[var(--border)] bg-[var(--panel)] rounded-[3px] overflow-hidden">
      {title !== undefined && (
        <div className="flex items-center justify-between px-3 py-1.5 border-b border-[var(--border)] bg-[var(--bg)]/50">
          <span className="font-mono text-[11px] text-[var(--muted)]">{title}</span>
          <CopyButton text={code} label={copyLabel} />
        </div>
      )}
      <div className="relative min-w-0">
        <pre
          className={`m-0 p-3.5 md:p-4 font-mono text-xs md:text-[12.5px] leading-relaxed code-scroll ${
            wrap ? 'whitespace-pre-wrap [overflow-wrap:anywhere]' : 'whitespace-pre overflow-x-auto'
          }`}
        >
          <code>
            {lines.map((line, i) => (
              <div key={i}>{renderHighlightedLine(line)}</div>
            ))}
          </code>
        </pre>
      </div>
    </div>
  );
};

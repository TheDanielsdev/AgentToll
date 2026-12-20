import React from 'react';

/**
 * Hand-authored 30° isometric SVG diagram (viewBox 1200x800).
 *
 * Colour semantics:
 *   - Amber (#FFB224): slab edge glow, 402 gate pulse, per-post pricing, x402 chip
 *   - Mint  (#4ADE9C): // signed token, // 200 ok
 */
export const HeroDiagram: React.FC = () => {
  const makeIso = (ox: number, oy: number) => (u: number, v: number, z = 0): [number, number] => [
    Math.round((ox + (u - v) * 0.866) * 10) / 10,
    Math.round((oy + (u + v) * 0.5 - z) * 10) / 10,
  ];

  const poly = (pts: [number, number][]) => pts.map(([x, y]) => `${x},${y}`).join(' ');

  const boxFaces = (
    iso: (u: number, v: number, z?: number) => [number, number],
    u0: number,
    v0: number,
    u1: number,
    v1: number,
    z: number,
    h: number
  ) => {
    const t0 = iso(u0, v0, z + h);
    const t1 = iso(u1, v0, z + h);
    const t2 = iso(u1, v1, z + h);
    const t3 = iso(u0, v1, z + h);
    const b1 = iso(u1, v0, z);
    const b2 = iso(u1, v1, z);
    const b3 = iso(u0, v1, z);
    return {
      top: poly([t0, t1, t2, t3]),
      right: poly([t1, t2, b2, b1]),
      left: poly([t3, t2, b2, b3]),
      centerTop: iso((u0 + u1) / 2, (v0 + v1) / 2, z + h),
    };
  };

  // 1. AI Crawler cube (bottom-left)
  const isoCrawler = makeIso(185, 445);
  const crawlerBox = boxFaces(isoCrawler, -26, -26, 26, 26, 0, 34);

  // 2. WordPress Site Slab (centre, 3x3 grid)
  const isoSite = makeIso(495, 365);
  const siteBase = boxFaces(isoSite, -84, -84, 84, 84, 0, 16);
  const siteTiles = [
    'post', 'post', 'rest api',
    'llms.txt', 'meta box', 'pricing',
    'exempt', 'logs', 'cli',
  ];
  const underTiles = [
    'post #1 $0.005',
    'post #2 $0.005',
    'post #3 $0.010',
    '+N more',
  ];

  // 3. 402 Gate cube (top-centre-right)
  const isoGate = makeIso(675, 165);
  const gateBox = boxFaces(isoGate, -26, -26, 26, 26, 0, 34);

  // 4. Settlement Rail (right, strictly ABOVE text zone y < 500)
  const isoRail = makeIso(955, 290);
  const railBox = boxFaces(isoRail, -96, -34, 96, 34, 0, 12);
  const chip1 = boxFaces(isoRail, -84, -24, -30, 24, 12, 6);
  const chip2 = boxFaces(isoRail, -22, -24, 34, 24, 12, 6);
  const chip3 = boxFaces(isoRail, 42, -24, 86, 24, 12, 6);

  const pathCodeToCrawler = 'M 185 250 L 185 385';
  const pathCrawlerToGate = 'M 218 418 L 365 215 L 628 148';
  const pathGateToSettlement = 'M 712 162 L 860 225';
  const pathTokenReturn = 'M 835 308 L 595 430 L 222 430';
  const pathContentServe = 'M 226 426 L 365 368';

  const strokeCube = 'rgba(154, 154, 154, 0.72)';
  const strokeCubeTop = 'rgba(200, 200, 205, 0.82)';

  return (
    <svg
      viewBox="0 0 1200 800"
      preserveAspectRatio="xMidYMid meet"
      className="w-full h-full select-none block"
      role="img"
      aria-labelledby="hero-diagram-title hero-diagram-desc"
    >
      <title id="hero-diagram-title">AgentToll HTTP 402 Micropayment Flow</title>
      <desc id="hero-diagram-desc">
        Isometric architecture diagram showing an AI crawler requesting a WordPress post, receiving an HTTP 402 Payment Required challenge from the 402 gate, settling payment through Base Sepolia x402 facilitators (x402.org, PayAI, Circle), receiving a settlement receipt, and unlocking the WordPress post content.
      </desc>

      <defs>
        <pattern id="isoGrid" width="60" height="34.64" patternUnits="userSpaceOnUse">
          <path
            d="M 0 17.32 L 30 0 L 60 17.32 L 30 34.64 Z"
            fill="none"
            stroke="rgba(255,255,255,0.035)"
            strokeWidth="0.75"
          />
        </pattern>

        <pattern id="hatchPattern" width="6" height="6" patternTransform="rotate(45)" patternUnits="userSpaceOnUse">
          <line x1="0" y1="0" x2="0" y2="6" stroke="rgba(255,178,36,0.28)" strokeWidth="1" />
        </pattern>

        <filter id="amberGlow" x="-30%" y="-30%" width="160%" height="160%">
          <feGaussianBlur stdDeviation="4" result="blur" />
          <feMerge>
            <feMergeNode in="blur" />
            <feMergeNode in="SourceGraphic" />
          </feMerge>
        </filter>
      </defs>

      <rect width="1200" height="800" fill="url(#isoGrid)" />

      {/* =================================================================== */}
      {/* GROUP: paths                                                        */}
      {/* =================================================================== */}
      <g id="paths">
        <path data-avoid="path-code" d={pathCodeToCrawler} fill="none" stroke="rgba(154,154,154,0.45)" strokeWidth="1" />

        <path data-avoid="path-req" id="p-req" d={pathCrawlerToGate} fill="none" stroke="rgba(154,154,154,0.5)" strokeWidth="1" />
        <text
          data-diagram-label
          x="455"
          y="178"
          transform="rotate(-14 455 178)"
          className="font-mono hidden lg:block"
          fontSize="11"
          fill="#FFB224"
        >
          402 Payment Required
        </text>

        <path data-avoid="path-settle" id="p-settle" d={pathGateToSettlement} fill="none" stroke="rgba(154,154,154,0.5)" strokeWidth="1" />

        <path
          data-avoid="path-token"
          id="p-token"
          d={pathTokenReturn}
          fill="none"
          stroke="rgba(74, 222, 156, 0.65)"
          strokeWidth="1.2"
          strokeDasharray="5 4"
        />
        <text
          data-diagram-label
          x="655"
          y="416"
          transform="rotate(-26 655 416)"
          className="font-mono"
          fontSize="11"
          fill="#4ADE9C"
        >
          // signed token
        </text>

        <path
          data-avoid="path-content"
          id="p-content"
          d={pathContentServe}
          fill="none"
          stroke="rgba(74, 222, 156, 0.65)"
          strokeWidth="1.2"
          strokeDasharray="4 4"
        />
        <text
          data-diagram-label
          x="252"
          y="392"
          transform="rotate(-22 252 392)"
          className="font-mono"
          fontSize="11"
          fill="#4ADE9C"
        >
          // 200 ok
        </text>

        {/* Sequential traveling dots */}
        <circle r="3.5" fill="#ffffff" className="motion-dot">
          <animateMotion dur="9s" repeatCount="indefinite" keyPoints="0;1;1" keyTimes="0;0.24;1" calcMode="linear">
            <mpath href="#p-req" />
          </animateMotion>
          <animate attributeName="opacity" values="1;1;0;0" keyTimes="0;0.23;0.25;1" dur="9s" repeatCount="indefinite" />
        </circle>

        <circle r="3.5" fill="#FFB224" className="motion-dot">
          <animateMotion dur="9s" repeatCount="indefinite" keyPoints="0;0;1;1" keyTimes="0;0.28;0.45;1" calcMode="linear">
            <mpath href="#p-settle" />
          </animateMotion>
          <animate attributeName="opacity" values="0;0;1;1;0;0" keyTimes="0;0.27;0.29;0.44;0.46;1" dur="9s" repeatCount="indefinite" />
        </circle>

        <circle r="3.5" fill="#4ADE9C" className="motion-dot">
          <animateMotion dur="9s" repeatCount="indefinite" keyPoints="0;0;1;1" keyTimes="0;0.48;0.70;1" calcMode="linear">
            <mpath href="#p-token" />
          </animateMotion>
          <animate attributeName="opacity" values="0;0;1;1;0;0" keyTimes="0;0.47;0.49;0.69;0.71;1" dur="9s" repeatCount="indefinite" />
        </circle>

        <circle r="3.5" fill="#4ADE9C" className="motion-dot">
          <animateMotion dur="9s" repeatCount="indefinite" keyPoints="0;0;1;1" keyTimes="0;0.72;0.90;1" calcMode="linear">
            <mpath href="#p-content" />
          </animateMotion>
          <animate attributeName="opacity" values="0;0;1;1;0;0" keyTimes="0;0.71;0.73;0.89;0.91;1" dur="9s" repeatCount="indefinite" />
        </circle>
      </g>

      {/* =================================================================== */}
      {/* GROUP: crawler                                                      */}
      {/* =================================================================== */}
      <g id="crawler" data-avoid="crawler">
        <polygon points={crawlerBox.left} fill="#0f0f0f" stroke={strokeCube} strokeWidth="1" />
        <polygon points={crawlerBox.right} fill="#141416" stroke={strokeCube} strokeWidth="1" />
        <polygon points={crawlerBox.top} fill="#222226" stroke={strokeCubeTop} strokeWidth="1" />
        <text
          x={crawlerBox.centerTop[0]}
          y={crawlerBox.centerTop[1] + 4}
          textAnchor="middle"
          className="font-mono"
          fontSize="12"
          fontWeight="600"
          fill="#f2f2f2"
        >
          &lt;/&gt;
        </text>
        <text
          data-diagram-label
          x="130"
          y="505"
          className="font-mono"
          fontSize="11"
          fill="#98989f"
        >
          // ai crawler
        </text>
      </g>

      {/* =================================================================== */}
      {/* GROUP: site                                                         */}
      {/* =================================================================== */}
      <g id="site" data-avoid="site">
        <g className="anim-under-reveal">
          {underTiles.map((label, idx) => {
            const row = Math.floor(idx / 2);
            const col = idx % 2;
            const u0 = -76 + col * 78;
            const v0 = -76 + row * 78;
            const tile = boxFaces(isoSite, u0, v0, u0 + 70, v0 + 70, -8, 6);
            const isHatch = idx === 3;
            return (
              <g key={label}>
                <polygon
                  points={tile.top}
                  fill={isHatch ? 'url(#hatchPattern)' : '#1c1810'}
                  stroke="rgba(255, 178, 36, 0.55)"
                  strokeWidth="0.9"
                />
                <text
                  x={tile.centerTop[0]}
                  y={tile.centerTop[1] + 3}
                  textAnchor="middle"
                  className="font-mono hidden lg:block"
                  fontSize="8.5"
                  fill={isHatch ? '#98989f' : '#FFB224'}
                >
                  {label}
                </text>
              </g>
            );
          })}
        </g>

        <g className="anim-slab-lift">
          <polygon points={siteBase.left} fill="#0f0f0f" stroke={strokeCube} strokeWidth="1" />
          <polygon points={siteBase.right} fill="#141416" stroke={strokeCube} strokeWidth="1" />
          <polygon points={siteBase.top} fill="#1e1e23" stroke="#FFB224" strokeWidth="1.5" filter="url(#amberGlow)" />

          {siteTiles.map((label, idx) => {
            const row = Math.floor(idx / 3);
            const col = idx % 3;
            const u0 = -74 + col * 51;
            const v0 = -74 + row * 51;
            const tile = boxFaces(isoSite, u0, v0, u0 + 44, v0 + 44, 16, 4);
            const isServedTile = idx === 0;
            return (
              <g key={`${label}-${idx}`}>
                <polygon
                  points={tile.top}
                  className={isServedTile ? 'anim-tile-serve' : ''}
                  fill="rgba(255,255,255,0.04)"
                  stroke="rgba(154,154,154,0.4)"
                  strokeWidth="0.85"
                />
                <text
                  x={tile.centerTop[0]}
                  y={tile.centerTop[1] + 3}
                  textAnchor="middle"
                  className="font-mono hidden lg:block"
                  fontSize="7.8"
                  fill={isServedTile ? '#f2f2f2' : '#a1a1aa'}
                >
                  {label}
                </text>
              </g>
            );
          })}

          <text
            data-diagram-label
            x="495"
            y="252"
            textAnchor="middle"
            className="font-mono"
            fontSize="11"
            fill="#98989f"
          >
            // your wordpress site
          </text>
        </g>
      </g>

      {/* =================================================================== */}
      {/* GROUP: gate                                                         */}
      {/* =================================================================== */}
      <g id="gate" data-avoid="gate">
        <polygon points={gateBox.left} fill="#0f0f0f" stroke={strokeCube} strokeWidth="1" />
        <polygon points={gateBox.right} fill="#141416" stroke={strokeCube} strokeWidth="1" />
        <polygon points={gateBox.top} className="anim-gate-pulse" fill="#222226" stroke={strokeCubeTop} strokeWidth="1.2" />
        <text
          x={gateBox.centerTop[0]}
          y={gateBox.centerTop[1] + 4}
          textAnchor="middle"
          className="font-mono"
          fontSize="12"
          fontWeight="600"
          fill="#FFB224"
        >
          402
        </text>
        <text
          data-diagram-label
          x="675"
          y="108"
          textAnchor="middle"
          className="font-mono"
          fontSize="11"
          fill="#98989f"
        >
          // 402 gate
        </text>
      </g>

      {/* =================================================================== */}
      {/* GROUP: settlement                                                   */}
      {/* =================================================================== */}
      <g id="settlement" data-avoid="settlement">
        <polygon points={railBox.left} fill="#0f0f0f" stroke={strokeCube} strokeWidth="1" />
        <polygon points={railBox.right} fill="#141416" stroke={strokeCube} strokeWidth="1" />
        <polygon points={railBox.top} fill="#202025" stroke={strokeCubeTop} strokeWidth="1" />

        {[
          { box: chip1, label: 'x402.org', accent: false },
          { box: chip2, label: 'payai · usdc', accent: true },
          { box: chip3, label: 'circle', accent: false },
        ].map(({ box, label, accent }) => (
          <g key={label}>
            <polygon
              points={box.top}
              fill={accent ? 'rgba(255, 178, 36, 0.16)' : 'rgba(255,255,255,0.05)'}
              stroke={accent ? '#FFB224' : 'rgba(154,154,154,0.45)'}
              strokeWidth="0.9"
            />
            <text
              x={box.centerTop[0]}
              y={box.centerTop[1] + 3}
              textAnchor="middle"
              className="font-mono hidden lg:block"
              fontSize="7.8"
              fill={accent ? '#FFB224' : '#d4d4d8'}
            >
              {label}
            </text>
          </g>
        ))}

        <text
          data-diagram-label
          x="970"
          y="208"
          textAnchor="middle"
          className="font-mono"
          fontSize="11"
          fill="#98989f"
        >
          // settlement
        </text>
      </g>
    </svg>
  );
};

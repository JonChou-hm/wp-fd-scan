<?php
/**
 * Door-slot master switch artwork (decorative; the button carries the accessible name).
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;
?>
<svg viewBox="0 0 88 46" aria-hidden="true" focusable="false">
<defs>
<linearGradient id="bp-wood" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1c2a21"/><stop offset=".55" stop-color="#0f1813"/><stop offset="1" stop-color="#0a100c"/></linearGradient>
<linearGradient id="bp-brass" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f6e2a6"/><stop offset=".45" stop-color="#d4ae66"/><stop offset="1" stop-color="#8f6d2f"/></linearGradient>
<linearGradient id="bp-brassh" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#9a7838"/><stop offset=".3" stop-color="#e9cf8c"/><stop offset=".55" stop-color="#d4ae66"/><stop offset="1" stop-color="#8f6d2f"/></linearGradient>
<radialGradient id="bp-rivet" cx=".35" cy=".3" r=".75"><stop offset="0" stop-color="#fff3cf"/><stop offset=".4" stop-color="#d9b56e"/><stop offset="1" stop-color="#6e5220"/></radialGradient>
<radialGradient id="bp-glow" cx=".5" cy=".35" r=".75"><stop offset="0" stop-color="#fff0c2"/><stop offset=".3" stop-color="#ffc867"/><stop offset=".68" stop-color="#e08a2e"/><stop offset="1" stop-color="#7a3a10"/></radialGradient>
<radialGradient id="bp-spill" cx=".5" cy=".42" r=".5"><stop offset="0" stop-color="#ffc464" stop-opacity=".55"/><stop offset=".55" stop-color="#ffb347" stop-opacity=".18"/><stop offset="1" stop-color="#ffb347" stop-opacity="0"/></radialGradient>
<linearGradient id="bp-face" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#160d07"/><stop offset=".28" stop-color="#3b2415"/><stop offset=".6" stop-color="#55341e"/><stop offset="1" stop-color="#3e2616"/></linearGradient>
<linearGradient id="bp-iron" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2a362f"/><stop offset=".18" stop-color="#1b241f"/><stop offset=".85" stop-color="#121915"/><stop offset="1" stop-color="#0b100d"/></linearGradient>
<linearGradient id="bp-lip" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#000" stop-opacity=".6"/><stop offset="1" stop-color="#000" stop-opacity="0"/></linearGradient>
<linearGradient id="bp-cast" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#000" stop-opacity=".55"/><stop offset="1" stop-color="#000" stop-opacity="0"/></linearGradient>
<filter id="bp-grain" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".035 .9" numOctaves="2" seed="7"/><feColorMatrix values="0 0 0 0 .83  0 0 0 0 .68  0 0 0 0 .4  0 0 0 .9 -.32"/><feComposite in2="SourceGraphic" operator="in"/></filter>
<clipPath id="bp-win"><rect x="15" y="8" width="58" height="19" rx="2"/></clipPath>
<clipPath id="bp-eyel"><ellipse cx="37.6" cy="16.2" rx="4.3" ry="2.75"/></clipPath>
<clipPath id="bp-eyer"><ellipse cx="50.4" cy="16.2" rx="4.3" ry="2.75"/></clipPath>
</defs>
<!-- door panel -->
<rect x=".8" y=".8" width="86.4" height="44.4" rx="7" fill="url(#bp-wood)"/>
<rect x=".8" y=".8" width="86.4" height="44.4" rx="7" fill="#fff" filter="url(#bp-grain)" opacity=".16"/>
<rect x="3.6" y="3.6" width="80.8" height="38.8" rx="4.6" fill="none" stroke="#000" stroke-opacity=".55" stroke-width="1"/>
<rect x="4.3" y="4.3" width="79.4" height="37.4" rx="4" fill="none" stroke="#d4ae66" stroke-opacity=".2" stroke-width=".6"/>
<rect x=".8" y=".8" width="86.4" height="44.4" rx="7" fill="none" stroke="url(#bp-brass)" stroke-width="1.6"/>
<!-- light spilling out when open -->
<ellipse class="spill" cx="44" cy="17.5" rx="44" ry="20" fill="url(#bp-spill)"/>
<!-- rivets -->
<g>
<circle cx="7.2" cy="7.4" r="1.75" fill="#000" opacity=".45"/><circle cx="6.8" cy="7" r="1.6" fill="url(#bp-rivet)"/>
<circle cx="81.6" cy="7.4" r="1.75" fill="#000" opacity=".45"/><circle cx="81.2" cy="7" r="1.6" fill="url(#bp-rivet)"/>
<circle cx="7.2" cy="39.4" r="1.75" fill="#000" opacity=".45"/><circle cx="6.8" cy="39" r="1.6" fill="url(#bp-rivet)"/>
<circle cx="81.6" cy="39.4" r="1.75" fill="#000" opacity=".45"/><circle cx="81.2" cy="39" r="1.6" fill="url(#bp-rivet)"/>
</g>
<!-- brass slot frame -->
<rect x="12.3" y="5.6" width="63.4" height="24.4" rx="3.8" fill="#000" opacity=".5" transform="translate(.4 .8)"/>
<rect x="12.3" y="5.6" width="63.4" height="24.4" rx="3.8" fill="url(#bp-brass)"/>
<rect x="12.8" y="6.1" width="62.4" height="23.4" rx="3.4" fill="none" stroke="#fff6d8" stroke-opacity=".55" stroke-width=".5"/>
<!-- inside the slot -->
<g clip-path="url(#bp-win)">
<rect x="15" y="8" width="58" height="19" fill="url(#bp-glow)"/>
<rect class="dark" x="15" y="8" width="58" height="19" fill="#060403"/>
<g class="bp-figure">
<ellipse cx="44" cy="24" rx="15.5" ry="16" fill="url(#bp-face)"/>
<ellipse class="rim" cx="44" cy="24" rx="15.5" ry="16" fill="none" stroke="#ffd58a" stroke-width=".55"/>
<!-- hat brim + band -->
<path d="M29 4 L59 4 L60 9 Q44 8 28 9Z" fill="#17100a"/>
<path d="M19 11 C18.2 10.6 18.6 10.1 19.6 9.8 C26 8.8 33 8.3 44 8.3 C55 8.3 62 8.8 68.4 9.8 C69.4 10.1 69.8 10.6 69 11 C62 10.8 55 10.6 44 10.7 C33 10.6 26 10.8 19 11Z" fill="#0b0806"/>
<path d="M24 9.6 C32 8.7 56 8.7 64 9.6" fill="none" stroke="#5a4128" stroke-opacity=".7" stroke-width=".35"/>
<!-- brows -->
<path class="browl" d="M33.2 12.9 Q37.4 11.2 41.8 12.5" fill="none" stroke="#120a05" stroke-width="1.35" stroke-linecap="round"/>
<path class="browr" d="M46.2 12.5 Q50.6 11.2 54.8 12.9" fill="none" stroke="#120a05" stroke-width="1.35" stroke-linecap="round"/>
<!-- nose shadow + handlebar moustache -->
<path d="M44 17.6 Q45.6 21 44.9 22.3 Q44 22.8 43.1 22.3" fill="none" stroke="#2a180c" stroke-opacity=".6" stroke-width=".7" stroke-linecap="round"/>
<path d="M44 23.4 C42 22.3 39.4 22.4 37.6 23.8 C36.4 24.8 35 24.9 34.2 23.9 C34.3 25.9 36.6 26.6 38.8 25.6 C40.7 24.8 42.4 24.5 44 25 C45.6 24.5 47.3 24.8 49.2 25.6 C51.4 26.6 53.7 25.9 53.8 23.9 C53 24.9 51.6 24.8 50.4 23.8 C48.6 22.4 46 22.3 44 23.4Z" fill="#140b05"/>
</g>
<g class="eyes">
<!-- eyes -->
<g clip-path="url(#bp-eyel)">
<ellipse cx="37.6" cy="16.2" rx="4.3" ry="2.75" fill="#f4e8cc"/>
<g class="pupils"><circle cx="37.6" cy="16.3" r="1.75" fill="#1a0f08"/><circle class="glint" cx="38.25" cy="15.65" r=".5" fill="#fff"/></g>
<rect class="lidt" x="33" y="7.2" width="9.2" height="6.3" fill="#3b2415"/>
<ellipse class="lidb" cx="37.6" cy="22.9" rx="5.6" ry="3.6" fill="#4a2d1a"/>
</g>
<g clip-path="url(#bp-eyer)">
<ellipse cx="50.4" cy="16.2" rx="4.3" ry="2.75" fill="#f4e8cc"/>
<g class="pupils"><circle cx="50.4" cy="16.3" r="1.75" fill="#1a0f08"/><circle class="glint" cx="51.05" cy="15.65" r=".5" fill="#fff"/></g>
<rect class="lidt" x="45.8" y="7.2" width="9.2" height="6.3" fill="#3b2415"/>
<ellipse class="lidb" cx="50.4" cy="22.9" rx="5.6" ry="3.6" fill="#4a2d1a"/>
</g>
<ellipse cx="37.6" cy="16.2" rx="4.3" ry="2.75" fill="none" stroke="#1a0f08" stroke-opacity=".55" stroke-width=".45"/>
<ellipse cx="50.4" cy="16.2" rx="4.3" ry="2.75" fill="none" stroke="#1a0f08" stroke-opacity=".55" stroke-width=".45"/>
</g>
<!-- the sliding shutter -->
<g class="shutter">
<rect x="15" y="3.5" width="58" height="4.5" fill="url(#bp-cast)" opacity=".8"/>
<rect x="15" y="8" width="58" height="19.5" fill="url(#bp-iron)"/>
<line x1="15" y1="8.45" x2="73" y2="8.45" stroke="#d4ae66" stroke-opacity=".45" stroke-width=".6"/>
<line x1="18" y1="12.6" x2="70" y2="12.6" stroke="#000" stroke-opacity=".45" stroke-width=".6"/>
<line x1="18" y1="13.2" x2="70" y2="13.2" stroke="#d4ae66" stroke-opacity=".12" stroke-width=".5"/>
<line x1="18" y1="22.6" x2="70" y2="22.6" stroke="#000" stroke-opacity=".45" stroke-width=".6"/>
<line x1="18" y1="23.2" x2="70" y2="23.2" stroke="#d4ae66" stroke-opacity=".12" stroke-width=".5"/>
<!-- brass slide handle -->
<rect x="36.4" y="17.2" width="15.2" height="3.6" rx="1.8" fill="#000" opacity=".5"/>
<rect x="36" y="16.4" width="15.2" height="3.6" rx="1.8" fill="url(#bp-brass)"/>
<rect x="37.2" y="16.85" width="12.8" height=".8" rx=".4" fill="#fff6d8" opacity=".65"/>
<circle cx="34.4" cy="18.2" r=".8" fill="url(#bp-rivet)"/><circle cx="52.8" cy="18.2" r=".8" fill="url(#bp-rivet)"/>
</g>
<rect x="15" y="8" width="58" height="2.6" fill="url(#bp-lip)"/>
</g>
<rect x="15" y="8" width="58" height="19" rx="2" fill="none" stroke="#000" stroke-opacity=".6" stroke-width=".9"/>
<!-- private plaque -->
<rect x="24.5" y="32.2" width="39" height="7.6" rx="1.3" fill="#000" opacity=".45" transform="translate(.3 .6)"/>
<rect x="24.5" y="32.2" width="39" height="7.6" rx="1.3" fill="url(#bp-brassh)"/>
<circle cx="26.6" cy="36" r=".55" fill="#6e5220"/><circle cx="61.4" cy="36" r=".55" fill="#6e5220"/>
<text x="44.45" y="37.85" text-anchor="middle" font-family="Georgia,'Noto Serif','Times New Roman',serif" font-size="3.75" letter-spacing=".9" fill="#fff3cf" opacity=".5">PRIVATE</text>
<text x="44.45" y="37.45" text-anchor="middle" font-family="Georgia,'Noto Serif','Times New Roman',serif" font-size="3.75" letter-spacing=".9" fill="#2b1f0c">PRIVATE</text>
</svg>

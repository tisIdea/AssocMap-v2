---
name: "AssocMap — BFAR Region VII Livelihood Management"
description: "Clean, high-craft operational design system for AssocMap, pairing deep maritime blue and muted moss green with warm-white surfaces and thin borders."
---

## Overview

AssocMap is a desktop-first PWA used by BFAR Region VII staff and fisherfolk associations across Central Visayas to register, monitor, and manage aquaculture and livelihood projects. The visual language is **Corporate / Modern** with an emphasis on clarity, scannability, and field-ready trustworthiness: deep maritime blue anchors primary actions and navigation, muted moss green highlights coastal aquaculture accents and positive progress, and warm-white surfaces with crisp 1px borders keep dense project tables effortless to scan.

## Colors

The palette balances institutional authority with coastal warmth:

- **Primary (Deep Maritime Blue):** `#0E4B75` drives primary actions (such as **New Project**), active sidebar states, and interactive focus rings.
- **Secondary (Muted Moss Green):** `#45664E` provides a grounded coastal accent for aquaculture tags, secondary indicators, and active progress.
- **Warm-White Surfaces:** `#FAF9F6` base canvas paired with `#FFFFFF` elevated cards/tables and `#F4F3EE` subtle container fills, avoiding sterile clinical white.
- **Status & Semantic Roles:** High-contrast text-labeled status pairs ensure **Delayed Start**, **In Progress**, **Planned**, and **Completed** states are unmistakable without relying on color alone.

```yaml
colors:
  status-active-bg: "#E8F3EC"
  status-active-text: "#1E4D31"
  status-delayed-bg: "#FEF3E2"
  status-delayed-text: "#8C4A08"
  status-planned-bg: "#E8F2FF"
  status-planned-text: "#0E4B75"
  status-hold-bg: "#FEECEB"
  status-hold-text: "#931A1A"
  light:
    primary: "#0E4B75"
    on-primary: "#FFFFFF"
    primary-container: "#DCEAF6"
    on-primary-container: "#093352"
    secondary: "#45664E"
    on-secondary: "#FFFFFF"
    secondary-container: "#DCE9DF"
    on-secondary-container: "#243D2B"
    tertiary: "#8C4A08"
    on-tertiary: "#FFFFFF"
    tertiary-container: "#FEF3E2"
    on-tertiary-container: "#5C2F04"
    error: "#BA1A1A"
    on-error: "#FFFFFF"
    error-container: "#FFDAD6"
    on-error-container: "#93000A"
    background: "#FAF9F6"
    on-background: "#191C1E"
    surface: "#FAF9F6"
    surface-dim: "#E8E6DF"
    surface-bright: "#FFFFFF"
    surface-container-lowest: "#FFFFFF"
    surface-container-low: "#F4F3EE"
    surface-container: "#ECEBE5"
    surface-container-high: "#E4E3DC"
    surface-container-highest: "#DCDAD2"
    on-surface: "#191C1E"
    surface-variant: "#E6E8E4"
    on-surface-variant: "#495057"
    outline: "#72787F"
    outline-variant: "#DDDBD3"
    inverse-surface: "#2E3134"
    inverse-on-surface: "#F4F3EE"
    inverse-primary: "#9BCBFC"
    sidebar-bg: "#0B3B5E"
    sidebar-surface-active: "#185582"
    on-sidebar: "#F0F5F9"
    on-sidebar-muted: "#B4CCE0"
  dark:
    primary: "#9BCBFC"
    on-primary: "#003354"
    primary-container: "#0E4B75"
    on-primary-container: "#CEE5FF"
    secondary: "#ABCFB2"
    on-secondary: "#173722"
    secondary-container: "#2E4E37"
    on-secondary-container: "#C7ECCE"
    tertiary: "#FDB974"
    on-tertiary: "#4A2800"
    tertiary-container: "#6B3D00"
    on-tertiary-container: "#FFDCBE"
    error: "#FFB4AB"
    on-error: "#690005"
    error-container: "#93000A"
    on-error-container: "#FFDAD6"
    background: "#111416"
    on-background: "#E2E2E6"
    surface: "#111416"
    surface-dim: "#111416"
    surface-bright: "#37393D"
    surface-container-lowest: "#0C0E11"
    surface-container-low: "#191C1F"
    surface-container: "#1D2023"
    surface-container-high: "#282A2D"
    surface-container-highest: "#333538"
    on-surface: "#E2E2E6"
    surface-variant: "#41474E"
    on-surface-variant: "#C1C7CF"
    outline: "#8B9199"
    outline-variant: "#41474E"
    inverse-surface: "#E2E2E6"
    inverse-on-surface: "#2E3134"
    inverse-primary: "#2E628D"
    sidebar-bg: "#082840"
    sidebar-surface-active: "#124266"
    on-sidebar: "#F0F5F9"
    on-sidebar-muted: "#9DBAD1"
```

## Typography

Typography uses **Wix Madefor Display** for page titles and section headings, paired with **Instrument Sans** for dense table rows, filter controls, and body copy. **Source Code Pro** is reserved for project IDs, batch codes, and tabular reference numbers. All table dates and numeric counts use `tabular-nums` for vertical alignment.

```yaml
typography:
  display-lg:
    fontFamily: "Wix Madefor Display"
    fontSize: 36px
    fontWeight: 700
    lineHeight: 44px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Wix Madefor Display"
    fontSize: 28px
    fontWeight: 700
    lineHeight: 36px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: "Wix Madefor Display"
    fontSize: 24px
    fontWeight: 600
    lineHeight: 32px
    letterSpacing: -0.25px
  headline-md:
    fontFamily: "Wix Madefor Display"
    fontSize: 20px
    fontWeight: 600
    lineHeight: 28px
    letterSpacing: -0.15px
  title-md:
    fontFamily: "Instrument Sans"
    fontSize: 16px
    fontWeight: 600
    lineHeight: 24px
  title-sm:
    fontFamily: "Instrument Sans"
    fontSize: 14px
    fontWeight: 600
    lineHeight: 20px
  body-md:
    fontFamily: "Instrument Sans"
    fontSize: 14px
    fontWeight: 400
    lineHeight: 20px
  body-sm:
    fontFamily: "Instrument Sans"
    fontSize: 13px
    fontWeight: 400
    lineHeight: 18px
  label-lg:
    fontFamily: "Instrument Sans"
    fontSize: 14px
    fontWeight: 500
    lineHeight: 20px
  label-md:
    fontFamily: "Instrument Sans"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
  label-sm:
    fontFamily: "Instrument Sans"
    fontSize: 11px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.4px
  mono-sm:
    fontFamily: "Source Code Pro"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
```

## Layout & Spacing

AssocMap uses a persistent **App Shell** with a slim, collapsible grouped left sidebar (`224px` expanded, `64px` collapsed) and a `56px` sticky top header bar. Main workspace content sits on a light neutral `#FAF9F6` canvas with `24px` page margins on desktop (`1280px`+), `16px` gutters between filter controls and cards, and a **compact table density** (`44px`–`48px` row height) so field officers and administrators can scan 10+ projects without excessive scrolling.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 12px
  gutter-lg: 16px
  gutter-xl: 24px
  section: 32px
  page-margin: 24px
```

## Elevation & Depth

Hierarchy pairs **Low-Contrast Outlines** with subtle ambient elevation on white content surfaces. The warm-white `#FAF9F6` page canvas frames `#FFFFFF` (`surface-container-lowest`) cards and tables bounded by crisp `1px` `outline-variant` (`#DDDBD3`) borders and a light ambient shadow (`shadow-sm`). Sticky headers and dropdown popovers use a subtle `1px` bottom/perimeter border and minimal ambient shadow (`0 1px 3px rgba(25,28,30,0.06)`) to stay grounded.

## Shapes

Corners are clean, structured, and restrained—neither sharp-brutalist nor overly pill-heavy. Buttons, inputs, and table containers use `6px` (`DEFAULT`) to `8px` (`md`) radii, while status badges use `9999px` (`full`) or `6px` (`DEFAULT`) depending on density.

```yaml
rounded:
  sm: 4px
  DEFAULT: 6px
  md: 8px
  lg: 12px
  xl: 16px
  full: 9999px
```

## Motion & Micro-interaction

Interactions are crisp and functional. Hover states on table rows, sidebar items, and filter dropdowns respond in `120ms` (`ease-out`). Sidebar collapse/expand and drawer transitions use `200ms` (`cubic-bezier(0.2, 0, 0, 1)`). Respect `prefers-reduced-motion` and never animate layout-thrashing properties unnecessarily.

```yaml
motion:
  state-change:
    duration: 120ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 200ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 150ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
```

## Voice & Content Strategy

Copy is direct, institutional, and field-oriented—built for BFAR Region VII staff and fisherfolk association officers:

- **Tone:** Clear, factual, and operational. Avoid marketing fluff.
- **Capitalisation:** Sentence case for page titles and table headers (`Projects and monitoring`, `Planned start`, `Actual start`); Title Case for proper nouns, associations, and status labels (`Delayed Start`, `Alcantara Association`).
- **Action Labels:** Use clear verb-noun pairs (`New Project`, `Export CSV`, `Clear filters`).
- **Dates & Numbers:** Format dates consistently as `MMM D, YYYY` (e.g., `Mar 15, 2026`), or `—` when an actual start has not yet occurred. Use `tabular-nums` on all date and count columns.

## Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Badge** → `@components/badge.html` — `badge-status-delayed`, `badge-status-active`, `badge-status-planned`, `badge-status-completed`
- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Input Field** → `@components/input-field.html` — `input-field-text`, `input-field-icon`
- **Select** → `@components/select.html` — `select-native`, `select-custom`
- **Table** → `@components/table.html` — `table-standard`, `table-interactive`, `table-selectable`

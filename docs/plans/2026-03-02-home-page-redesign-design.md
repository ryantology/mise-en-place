# Home Page Redesign — "The Prep Station"

## Concept

Redesign the home page using skeuomorphic references to professional kitchen mise en place. The page evokes a brushed stainless steel prep station — clean, professional, everything in its place. Chaotic decorative accents (scattered spice, herb stems) appear at low opacity as background texture, representing the disorder the app tames. The palette is almost entirely monochrome (warm steel grays and charcoal), with color used only as rare punctuation.

## Aesthetic Direction

- **Material:** Brushed stainless steel — CSS gradient/noise texture, not a photo. Warm undertones.
- **Palette:** Monochrome-dominant. Warm gray steel background (~oklch(0.92 0.005 80)), matte charcoal for text and strong elements, near-white for highlights. Color (copper, sage) used extremely sparingly — a single hover state or one decorative dot, not a theme.
- **Typography:** Instrument Sans for body. Add a display/headline font — condensed serif or slab serif with the feel of stamped metal or engraved equipment labels.
- **Mood:** Professional kitchen. Confident, clean, unhurried. Not cozy, not clinical.

## Page Structure

### 1. Refined Navbar

Enhance the existing AppLayout navbar to match the new aesthetic:
- Slightly taller with subtle bottom shadow (replacing hard border)
- Brand name ("Mise En Place") in the display font
- Steel-toned background
- Navigation links with slightly bolder weight

### 2. Hero Section

Full-width, centered content with generous vertical padding.

- **Headline:** Large display font. "Every recipe, in its place." — short, declarative.
- **Subtitle:** Single line, muted gray. "Paste a recipe URL. Get three clean sections: shopping list, prep, and steps."
- **CTAs:** Two buttons. Primary ("Add a Recipe") in dark charcoal with subtle inset/pressed feel. Secondary ("View Recipes") as understated outline.
- **Chaos accents:** Small CSS-drawn shapes scattered loosely around the hero edges at very low opacity (0.08-0.12). Monochrome only.
  - Small circles at random positions/rotations (peppercorns/scattered spice)
  - Thin angled lines (herb stems/scattered utensils)
  - Felt more than seen — atmospheric, not illustrative
  - Contained to the hero section only

### 3. Feature Cards — "Three Prep Containers"

Three cards representing Shopping List, Mise En Place, and Cooking Steps.

- **Card styling:** Stainless steel prep container seen from above. Subtle inner shadow for a "basin" effect, thin border with metallic highlight on top edge, rounded corners. Slightly lighter steel tone than page background.
- **Card content:**
  - Label at top: uppercase, letterspaced, muted — styled like stamped/embossed metal text
  - Brief description (1 line) of what the section contains
  - Subtle monochrome line-art icon below
- **Layout:** Three columns on desktop, stacked on mobile. Max-width wider than current (max-w-6xl or 7xl). Generous gaps.
- **No color:** Cards stay fully monochrome. Differentiation through labels and content.

### 4. "How It Works" Flow

Simple horizontal process diagram below the feature cards.

- Three inline steps: **Paste URL** → **AI Formats** → **Print**
- Connected by thin dashed/dotted lines — like measurement markings on a steel ruler
- Each step: small monochrome icon + short label (2-3 words)
- Understated — minimal vertical space, muted tones
- Communicates simplicity without over-explaining

### 5. Bottom CTA

Single centered "Add a Recipe" button below the flow. Quiet, not a second hero — just gives scrollers a way to act without scrolling back up.

## Technical Scope

- Modify `Home.vue` (main page component)
- Modify `AppLayout.vue` (navbar refinements — conditional or global)
- Update `app.css` with new design tokens (steel background, metallic accents)
- Add display font (via Google Fonts or self-hosted)
- All decorative elements are pure CSS (no images)
- Responsive: three-column cards collapse to single column on mobile, hero stays centered

# iEMS Project Architecture & Design Standards

Har ek aage ke design aur development me ye strict rules follow honge:

## 1. Folder & File Naming Conventions (`viros_` Prefix)
- **CSS Files**: Hamesha `viros_css/` folder ke andar honge, aur har file ka naam `viros_` prefix se start hoga (e.g. `viros_style.css`, `viros_dashboard.css`).
- **JavaScript Files**: Hamesha `viros_js/` folder ke andar honge, aur har file ka naam `viros_` prefix se start hoga (e.g. `viros_script.js`, `viros_auth.js`).
- **Images & Assets**: Hamesha `viros_images/` folder ke andar honge, aur har file me `viros_` prefix hoga (e.g. `viros_logo.png`, `viros_favicon.ico`).
- **PHP Includes / Components** (agar alag bane): `viros_includes/` with `viros_header.php`, `viros_footer.php`, etc.

## 2. UI / UX Design Standards
- **Color Palette**: Clean monochrome (White `#ffffff`, Page BG `#fbfbfb`, Text `#18181b`, Muted `#71717a`, Borders `#e4e4e7`, Dark primary buttons `#18181b`).
- **Typography**: `Plus Jakarta Sans`, clean font weights (400, 500, 600, 700).
- **Component Sizing**:
  - Compact, neat and proportional cards (`border-radius: 8px`).
  - Input field height: `38px` with embedded left icons (`padding-left: 34px`).
  - Subtle micro-interactions, border focus highlights, and smooth hover effects.
- **Branding**:
  - Logo: `Integral EMS` ([viros_images/viros_logo.png](file:///c:/xampp/htdocs/iEMS/viros_images/viros_logo.png))
  - Copyright Footer: `© [Year] Viros Entrepreneurs IT Solutions Pvt. Ltd. All rights reserved.`

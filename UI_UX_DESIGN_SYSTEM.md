# IHYAUSSUNNA – UI/UX Design System (Brand-Verified Specification)

---

## 1. Official Brand Asset Inspection

Design tokens were finalized strictly **after inspecting the official brand files** located in `public/uploads/`:
- **`markaz_logo.png`**: Geometric blue dome/arch monogram over bold lowercase `"markaz"` wordmark.
- **`mahabba_logo.png`**: Calligraphic Malayalam `"അൽ മഹബ്ബ"` logotype rendered in blue gradient tones.

### Extracted Brand Palette
| Token Name | Hex Value | Usage |
| :--- | :--- | :--- |
| **Markaz Institutional Navy** | `#0B4C8C` | Primary headers, primary CTAs, verified logo contrast, portal navigation active pills |
| **Royal Cerulean Blue** | `#166EB4` | Hero gradients, interactive hover states, active links |
| **Sky Azure Accent** | `#48AEE0` | Subtle highlights, secondary badges, chart series |
| **Light Institutional Canvas** | `#F8FAFC` / `#FFFFFF` | Light Mode default background and glass card surfaces |
| **Emerald Verified** | `#059669` | Verified deposits, paid monthly dues, active modules |
| **Amber Pending / Custody** | `#D97706` | Pending leader verification, Stage 1 cash custody, Audit Pending tags |
| **Crimson Reversal / Alert** | `#E11D48` | Discrepancies, rejected handovers, RBAC 403 notices, reversals |

---

## 2. Typography & Bilingual Support

- **Primary UI & Latin**: `Inter` & `Plus Jakarta Sans`
- **Malayalam Script**: `Noto Sans Malayalam` (`font-malayalam` utility class for crisp high-DPI rendering across public homepage, announcements, and receipt WhatsApp previews)
- **Authoritative Date/Time Display (`Asia/Kolkata`)**: `DD-MM-YYYY hh:mm:ss AM/PM`

---

## 3. Themes & Accessibility

- **Light Mode**: Default institutional presentation on both Public Website and Portal.
- **Dark Mode**: User-selectable toggle inside the Management Portal header (`#020617` slate canvas, accessible contrast ratios >= 4.5:1).

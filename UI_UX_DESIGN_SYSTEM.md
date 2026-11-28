# NEW AL MAHABAH – UI/UX Design System & Fintech Interface Guidelines

---

## 1. Visual Philosophy & Design Language

**NEW AL MAHABAH** replaces the dated aesthetic of the legacy PHP interface with a **premium, fintech-grade design system**. It blends the institutional prestige of **Ihyaussunna Markaz Students' Union (IMSU)** with modern financial terminal aesthetics inspired by Stripe, Brex, and Revolut.

- **Trust & Spiritual Identity**: Deep emerald greens and warm gold accents honoring the institution's tradition.
- **Precision & Transparency**: Crisp financial borders, monospaced numeric tabular data, and high-contrast status badges.
- **Speed & Accessibility**: Mobile-first ergonomics for field campaigners, fluid skeleton loading, and full WCAG 2.1 AA compliance.

---

## 2. Color Palette & Semantic Tokens

```mermaid
graph LR
    subgraph PrimaryBrand["Institutional Primary (Emerald)"]
        Emerald900["#064e3b (Primary Deep)"]
        Emerald600["#059669 (Primary Brand)"]
        Emerald500["#10b981 (Active Accent)"]
    end

    subgraph NeutralFintech["Fintech Neutrals (Slate/Navy)"]
        Slate950["#020617 (Dark Background)"]
        Slate900["#0f172a (Dark Surface)"]
        Slate800["#1e293b (Dark Card Border)"]
        Slate50["#f8fafc (Light Background)"]
    end

    subgraph StatusAccents["Financial Semantic Accents"]
        Gold500["#f59e0b (Target / Pending)"]
        Red500["#ef4444 (Overdue / Failed)"]
        Blue500["#3b82f6 (Online / Gateway)"]
    end
```

### Color Token Reference Table

| Semantic Role | Light Mode Value | Dark Mode Value | Usage |
| :--- | :--- | :--- | :--- |
| **Page Background** | `#F8FAFC` (`slate-50`) | `#0B0F19` (`rich-black`) | Core page canvas |
| **Card / Surface** | `#FFFFFF` (`white`) | `#111827` (`slate-900`) | Metric tiles, tables, modals |
| **Card Border** | `#E2E8F0` (`slate-200`) | `#1F2937` (`slate-800`) | Crisp hairline boundaries |
| **Primary Brand** | `#059669` (`emerald-600`) | `#10B981` (`emerald-500`) | Primary CTA buttons, verified indicators |
| **Primary Text** | `#0F172A` (`slate-900`) | `#F8FAFC` (`slate-50`) | Main headings, financial figures |
| **Secondary Text** | `#64748B` (`slate-500`) | `#94A3B8` (`slate-400`) | Metadata, helper labels, timestamps |
| **Success / Verified**| `#15803D` (`green-700`) | `#22C55E` (`green-500`) | Verified collections, delivered receipts |
| **Warning / Pending** | `#D97706` (`amber-600`) | `#F59E0B` (`amber-500`) | Pending collections, due installments |
| **Danger / Overdue** | `#DC2626` (`red-600`) | `#EF4444` (`red-500`) | Overdue pledges, failed WhatsApp |

---

## 3. Typography Hierarchy

The platform utilizes a dual-font system optimized for bilingual English and Malayalam rendering:
1. **Latin & Numerical**: `Inter` and `Space Grotesk` (clean, geometric legibility for financial numbers).
2. **Malayalam Script**: `Anek Malayalam` or `Noto Sans Malayalam` (smooth, modern open-type curves).

```css
/* Font Configuration */
:root {
  --font-sans: 'Inter', system-ui, -apple-system, sans-serif;
  --font-display: 'Space Grotesk', system-ui, sans-serif;
  --font-malayalam: 'Anek Malayalam', 'Manjari', sans-serif;
}
```

---

## 4. Reusable Core UI Components

### 4.1. Financial Stat Tile (`StatCard`)
- Clean surface with subtle elevation or border outline.
- Includes:
  - Metric title with icon.
  - Large tabular numeral (`text-3xl font-bold font-display`).
  - Subtitle with percentage change or progress comparison badge.
  - Interactive click state when linking to filtered views.

### 4.2. Campaign Speedometer & Circular Progress
- Interactive SVG gauge displaying total collection vs institutional target.
- Dynamic color shift: Red (< 30%) -> Amber (30% - 70%) -> Emerald (> 70%).

### 4.3. Data Table with Skeleton State (`DataTable`)
- Zero layout shift during pagination and filtering.
- Renders responsive pulse skeletons (`animate-pulse`) while asynchronous Server Actions execute.
- Row-level action buttons (View Receipt, Send WhatsApp, Verify).

### 4.4. Mobile Quick-Action Drawer (`ActionDrawer`)
- Swipeable bottom sheet for single-handed mobile usage.
- Used for recording donations, displaying dynamic UPI QR codes, and logging follow-up notes.

---

## 5. Mobile-First Responsive Breakpoints

| Viewport | Target Device | Layout Strategy |
| :--- | :--- | :--- |
| **Mobile (`< 640px`)** | Smartphones (Field Receivers) | Single-column stack, sticky bottom action bar, swipeable tabs, touch-friendly 48px tap targets. |
| **Tablet (`640px - 1024px`)** | iPads / Tablets (Class Leaders) | Two-column grid, compact table view, floating verification drawer. |
| **Desktop (`> 1024px`)** | Laptops / PCs (Accountants & Admins) | Collapsible dark sidebar, full financial terminal grid, multi-pane verification split view. |

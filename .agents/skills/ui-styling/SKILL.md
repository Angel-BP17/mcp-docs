---
name: ui-styling
description: "Governs UX/UI composition with shadcn/ui components (Radix UI + Tailwind), visual hierarchy, responsive page layouts (dashboards, forms, tables, dialogs), interactive states, and ARIA/keyboard accessibility. Use when designing or refining React + Inertia views. Delegates CSS @theme, OKLCH design tokens, and dark mode CSS rules to tailwind-design-system."
---

# UI Styling & UX Composition Skill (Shadcn UI)

> **Ámbito exclusivo:** Este skill gobierna **exclusivamente** la **composición UX/UI con Shadcn UI (Radix UI + Tailwind)**, jerarquía visual, layouts responsivos, estados interactivos (hover, focus, empty states, feedback) y accesibilidad en vistas React.
> **Frontera con otros skills:**
> - **Tokens OKLCH, `@theme`, dark mode y CSS-first (Tailwind v4):** delegados a **`tailwind-design-system`** y **`tailwindcss-development`** (`resources/css/app.css`).
> - **Nunca** crear `tailwind.config.js` ni instalar `next-themes` (este proyecto usa Tailwind v4 CSS-first con clase `.dark` gestionada en `AppLayout.jsx` / `GuestLayout.jsx`).

## When to Use This Skill

- Designing or improving UX/UI of React + Inertia pages (`Dashboard`, `Index`, `Form`, `Show`, `Login`)
- Composing accessible Shadcn UI primitives (`Card`, `Table`, `Dialog`, `AlertDialog`, `Select`, `Tabs`, `Badge`, `Alert`)
- Establishing visual hierarchy, spacing rhythm, and mobile-first responsive grids
- Ensuring keyboard navigation, focus rings, and ARIA compliance across interactive controls

## Core Stack in This Project

- **Component Layer:** Shadcn UI primitives under `resources/js/components/ui/` (built on `@radix-ui/*` + `class-variance-authority`)
- **Icons:** `lucide-react`
- **Routing & State:** `@inertiajs/react` (`Link`, `useForm`, `router`) + `route()` helper from `@/lib/utils`

## Reference Guides

- **Component catalog & composition patterns:** `references/shadcn-components.md`
- **ARIA, keyboard & focus accessibility:** `references/shadcn-accessibility.md`
- **Mobile-first breakpoints & responsive grids:** `references/tailwind-responsive.md`

## Best Practices

1. **Component Composition:** Build complex views from composable Shadcn UI primitives; avoid raw unstyled HTML controls when a UI primitive exists.
2. **Visual Hierarchy:** Group related metrics and actions cleanly; use `gap-*` instead of sibling margins; keep tables scannable with secondary metadata muted.
3. **Interactive & Empty States:** Always provide clear empty states, loading/disabled states on submit buttons (`processing`), and confirmation dialogs (`ConfirmDeleteDialog`) for destructive actions.
4. **Accessibility-First:** Pair every `Input`/`Select`/`Textarea` with `Label` (`htmlFor`/`id`), preserve visible focus rings, and surface inline validation errors cleanly.
5. **Token Compliance:** Consume semantic classes (`bg-card`, `text-muted-foreground`, `border-border`, `bg-primary`) defined by `tailwind-design-system` instead of hardcoded hex/RGB colors.

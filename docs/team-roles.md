# Team roles & permissions (Phase 1 — server-side)

| Role | Can |
|---|---|
| Owner | Everything: boards, members, invites, ownership. One owner per workspace in Phase 1. |
| Admin | Manage members and analytics, view all boards, Apify status. Cannot transfer ownership. |
| Editor | Create and edit boards, CSV import, demo data. Cannot manage members. |
| Viewer | Read-only: view dashboard, archive and boards. Cannot create, edit or delete. |

Enforcement: `Auth::requireRole()` in the router checks the role from
`workspace_members` on every protected POST. Hiding a button is never
authorization — a viewer calling an edit/delete endpoint directly gets
403. All creates, edits, deletes, invites and role changes are written
to `audit_logs`.

**Status note (latest phasing):** the Admin Panel access-keys UI is
now wired (`/admin/keys`, 2026-12-03) and the Team invite/member UI
is still NOT wired into the router. The role model,
`workspace_members` / `workspace_invitations` tables and server-side
checks above are implemented in `src/Auth.php` and ready for that
work. Invitations are single-use, token-hashed, 48h expiry (schema +
design); the invite accept flow ships with the Team UI in the next step.

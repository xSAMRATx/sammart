# SamMart — CI/CD and free live demo deployment

## CI (automatic)
`docs/github-actions/ci.yml` is the prepared workflow. Aziz one-time activation: copy it to `.github/workflows/ci.yml`, commit and push (assistant token lacks workflow scope). After activation it runs on every push/PR to `master`:
PHP 8.4 + Composer install, Node 24 + `npm ci`, TypeScript check, Vite build, `php artisan test`.

## CD (prepared)
`docs/github-actions/deploy.yml` is the prepared CD workflow. Copy it to `.github/workflows/deploy.yml` in the same activation commit. After activation it runs only after CI succeeds on `master` (or manually).
It triggers a Render deploy hook when the GitHub secret `RENDER_DEPLOY_HOOK_URL` exists; without the secret it safely skips.

## Recommended free demo: Render + Neon
Why: Render free web service can run the included Dockerfile; Neon free Postgres keeps data outside the ephemeral container.
Trade-off: free Render service sleeps when idle, first request can be slow. Good for CV demo, not real shop traffic.

### Aziz one-time steps
1. Create a free Neon Postgres database and copy its connection string.
2. Create a Render Web Service from `xSAMRATx/sammart` using Docker (or Blueprint with `render.yaml`).
3. Set Render env vars: `APP_KEY` (generate locally with `php artisan key:generate --show`), `APP_URL=https://<service>.onrender.com`, `DB_URL=<Neon connection string>`, `SEED_DEMO=true` for first deploy only, then set it back to `false`.
4. Optional Stripe test: `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`; webhook URL `https://<service>.onrender.com/api/stripe/webhook`.
5. Optional real email: set `MAIL_MAILER=resend` + `RESEND_API_KEY`, or SMTP vars. Demo default `log` sends nothing externally.
6. In Render, copy Deploy Hook URL. In GitHub repo Settings > Secrets and variables > Actions, add `RENDER_DEPLOY_HOOK_URL`.
7. Push/merge to `master`: CI runs first, CD triggers Render only after CI success.

## Other free options
- **Oracle Cloud Always Free VM:** best always-on free option, more setup (Docker, domain, HTTPS, backups).
- **Railway/Fly.io:** easy, but free allowance/credit rules change; verify before relying on zero cost.
- **Shared PHP hosting:** possible only if PHP 8.3+, Composer, queue/cron and document root control exist.

## Production notes
- Never seed demo accounts on a real shop. Demo seed is for CV demo only.
- `QUEUE_CONNECTION=sync` is demo-simple; real shop needs a queue worker + scheduler.
- Keep `APP_DEBUG=false`; secrets only in host/GitHub secret settings, never in git.

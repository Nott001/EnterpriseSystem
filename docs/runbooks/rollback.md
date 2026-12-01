# Roll back

Goes back one release in under five minutes.

1. Actions, **Deploy**, **Run workflow**. Choose the newest `v*` **tag** as the ref (the environment refuses branches) and the action `rollback`. Approve it.
2. The host switches to the release before the live one, checks its readiness, and returns to the live one if it is not ready. The workflow then puts back that release's `index.html` and runs the smoke test.
3. Running it again goes back one more, as long as the host still has it (five are kept). To go forward, deploy the next tag.

**Database:** migrations stay. One step back is safe under expand/contract; more than one step may not be, so check the migrations between the two releases first.

**Passwords:** after a rotation, a release from before it still uses the old `app_rw` password, which MySQL keeps valid until you discard it ([key-rotation.md](key-rotation.md)). Do not roll back past a discarded password.

**GitHub unavailable:** open a Session Manager session and run the command below. The page stays at the newer version until the workflow runs.

```bash
sudo ERP_PARAM_PREFIX=/app/preview /srv/app/current/infra/deploy/rollback.sh
```

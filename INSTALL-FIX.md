# AI Mirror — Workspace dev startup fix

Fixes the blank page and `Cannot access React before initialization` in BusinessWorkspace.jsx. Vite transforms the React dependency into a local const in development; the previous lazy declaration ran before that const. The React.lazy declaration now follows all imports. Existing workspace features and lazy loading remain.

1. Stop Vite with Ctrl+C.
2. Extract this ZIP. Merge its apps folder into C:\Users\ijasi\Desktop\ai-mirror, replacing BusinessWorkspace.jsx and adding the dev check script. Back up any custom changes first. No backend files, migrations or dependencies change.
3. Run:

```bat
cd C:\Users\ijasi\Desktop\ai-mirror\apps\web
node scripts/check-workspace-dev.mjs
node scripts/check-language-components.mjs
npm run build
npm run dev -- --force
```

Then open http://127.0.0.1:5173 and press Ctrl+F5. Keep Laravel running as usual. No Composer commands or migration rerun is required for this fix.

Validation: actual Vite dev-transformed dependency ordering and execution of the relevant transformed declarations passed; three-language component rendering and production build passed. The dev check temporarily uses port 5198 and shuts down its Vite process afterward. The existing >500 kB build advisory is separate from this startup error. Interactive Windows browser verification remains on your PC.

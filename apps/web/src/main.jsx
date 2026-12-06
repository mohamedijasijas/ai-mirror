import { tr, useLocale, localeTag, LanguageSwitcher } from "./i18n/react";
import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import roadmap from './roadmap.json';
import { STORAGE_KEY, validateTrial, readTrials, summarize } from './validation.mjs';
import './styles.css';
import AccountShell from './features/account/AccountShell';
import BusinessWorkspace from './features/account/BusinessWorkspace';
const blank = {
  provider: '',
  model: '',
  category: 'Tops',
  sample: '',
  seconds: '',
  cost: '',
  identity: '',
  garment: '',
  accepted: false,
  notes: ''
};
function NavIcon({
  index
}) {
  useLocale();
  const paths = ["M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z", "M8 5h13 M8 12h13 M8 19h13 M3 5h.01 M3 12h.01 M3 19h.01", "m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z", "m8 7-5 5 5 5 M16 7l5 5-5 5 M14 4l-4 16"];
  return <svg className="nav-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={paths[index % paths.length]} /></svg>;
}
function App({
  account
}) {
  useLocale();
  const [activeBusiness, setActiveBusiness] = useState(null);
  const logKey = STORAGE_KEY + ':' + account.user.id + ':' + (activeBusiness || 'none');
  const [page, setPage] = useState('My workspace');
  const [query, setQuery] = useState('');
  const [phase, setPhase] = useState('All phases');
  const [trials, setTrials] = useState([]);
  const [form, setForm] = useState(blank);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState('');
  const [api, setApi] = useState('Not checked');
  const [checking, setChecking] = useState(false);
  useEffect(() => {
    setTrials(activeBusiness ? readTrials(localStorage, logKey) : []);
  }, [logKey, activeBusiness]);
  const summary = summarize(trials);
  const tabs = ['My workspace', 'Overview', 'Build roadmap', 'AI validation', 'Setup guide'];
  function navigate(p) {
    setPage(p);
    setMessage('');
  }
  function saveTrial(e) {
    e.preventDefault();
    const e2 = validateTrial(form);
    setErrors(e2);
    if (Object.keys(e2).length) return;
    const next = [{
      ...form,
      id: crypto.randomUUID(),
      createdAt: new Date().toISOString()
    }, ...trials];
    try {
      localStorage.setItem(logKey, JSON.stringify(next));
      setTrials(next);
      setForm({
        ...blank
      });
      setMessage('Measurement saved in this browser. Export a backup before clearing browser data.');
    } catch {
      setMessage('Could not save. Browser storage may be full or disabled.');
    }
  }
  function remove(id) {
    const next = trials.filter(t => t.id !== id);
    try {
      localStorage.setItem(logKey, JSON.stringify(next));
      setTrials(next);
    } catch {
      setMessage('Could not update browser storage.');
    }
  }
  function exportTrials() {
    const url = URL.createObjectURL(new Blob([JSON.stringify({
      schemaVersion: 1,
      currency: 'USD',
      trials
    }, null, 2)], {
      type: 'application/json'
    }));
    const a = document.createElement('a');
    a.href = url;
    a.download = 'ai-mirror-validation.json';
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  async function checkApi() {
    setChecking(true);
    try {
      const response = await fetch('/api/v1/health', {
        signal: AbortSignal.timeout(5000)
      });
      const data = await response.json();
      if (!response.ok || data.service !== 'ai-mirror-api' || data.status !== 'ok') throw new Error();
      setApi('Connected · Laravel API');
    } catch {
      setApi('Unavailable · start Laravel on port 8000');
    } finally {
      setChecking(false);
    }
  }
  function field(key, label, type = 'text') {
    return <label key={key}>{tr(label)}<input required type={type} min={type === 'number' ? '0' : undefined} step={type === 'number' ? 'any' : undefined} value={form[key]} onChange={e => setForm({
        ...form,
        [key]: e.target.value
      })} aria-invalid={!!errors[key]} />{errors[key] && <small className="error">{tr(errors[key])}</small>}</label>;
  }
  return <div className="app"><aside><a className="brand" href="#" onClick={e => {
        e.preventDefault();
        navigate('Overview');
      }}><span className="brandmark">{"" + tr("m") + ""}</span>{"" + tr("mirror") + ""}<span className="brand-dot">.</span></a><div className="workspace"><span className="avatar">{"" + tr("AI") + ""}</span><div><strong>{"" + tr("AI Mirror SaaS") + ""}</strong><small>{"" + tr("Development workspace") + ""}</small></div></div><span className="nav-label">{"" + tr("PROJECT") + ""}</span><nav aria-label={tr("Project navigation")}>{tabs.map((tab, i) => <button key={tab} className={page === tab ? 'active' : ''} aria-current={page === tab ? 'page' : undefined} onClick={() => navigate(tab)}><NavIcon index={i} />{tr(tab)}{tab === 'AI validation' && <b>{trials.length}</b>}</button>)}</nav><div className="sidebar-bottom"><span className="pulse" />{"" + tr("Foundation / v0.1") + ""}<div>{"" + tr("Laravel API + React") + ""}<br />{"" + tr("Multi-tenant clothing SaaS") + ""}</div></div></aside>
 <div className="main"><header><LanguageSwitcher /><div className="breadcrumb">{"" + tr("Workspace") + " "}<span>/</span> <strong>{tr(page)}</strong></div><div className="header-right"><span className="badge">{"" + tr("Development") + ""}</span><div className="account-user"><button className="text-button" onClick={() => navigate('My workspace')}>{"" + tr("My workspace") + ""}</button><span className="account-name">{account.user.name}</span><button className="secondary" disabled={account.busy} onClick={account.logout}>{"" + tr("Sign out") + ""}</button></div></div></header><main>
 <div className="heading"><div><p className="eyebrow">{"" + tr("AI VIRTUAL TRY-ON / PROJECT 001") + ""}</p><h1>{page === 'My workspace' ? tr("Your business, in one place.") : page === 'Overview' ? tr("A new way to try on.") : page === 'AI validation' ? tr("Measure before you scale.") : page === 'Build roadmap' ? tr("From foundation to launch.") : tr("Your first local run.")}</h1><p className="muted">{page === 'My workspace' ? tr("Manage your workspaces, switch businesses and update your profile.") : page === 'Overview' ? tr("One platform. Independent shops. A more confident customer experience.") : page === 'AI validation' ? tr("Record real provider results to decide which garments are ready for a pilot.") : page === 'Build roadmap' ? tr("45 modules, ordered around dependencies and release checks.") : tr("Set up the API and web app on your Windows development machine.")}</p></div>{page === 'Overview' && <button className="primary" onClick={() => navigate('AI validation')}>{"" + tr("Open validation lab") + " "}<span>↗</span></button>}</div>
 {page === 'My workspace' && <BusinessWorkspace account={{
          ...account,
          onBusinessSelected: setActiveBusiness
        }} />}
 {page === 'Overview' && <><section className="hero"><div><span className="kicker">{"" + tr("WE\u2019RE BUILDING THE FOUNDATION") + ""}</span><h2>{"" + tr("The fitting room,") + ""}<br /><em>{"" + tr("reimagined.") + ""}</em></h2><p>{"" + tr("A subscription platform for clothing shops, with private customer sessions, AI-generated looks and photos customers can take home.") + ""}</p><button className="light" onClick={() => navigate('Build roadmap')}>{"" + tr("Explore the build plan") + " "}<span>→</span></button></div><div className="mirror-art" aria-hidden="true"><div className="arch"><div className="orb" /><div className="garment"><div className="neck" /><div className="shirt" /></div><div className="scan-line" /><div className="frame-corner" /></div><span className="art-chip">{"" + tr("\u2727 YOUR NEXT LOOK") + ""}</span><span className="art-note">{"" + tr("Concept illustration \xB7 no AI generation") + ""}</span></div></section>
 <div className="stats"><Stat label={tr("BUILD SCOPE")} value="45" note={tr("Modules planned")} /><Stat label={tr("CURRENT MILESTONE")} value="18" note={tr("Private media & consent")} /><Stat label={tr("REAL AI TRIALS")} value={trials.length} note={tr("Manually recorded results")} /><Stat label={tr("PROVIDER STATUS")} value="Pending" note={tr("Not yet connected")} /></div>
 <div className="two-columns"><section className="panel"><div className="panel-heading"><h3>{"" + tr("Start with what matters") + ""}</h3><span className="badge neutral">{"" + tr("Current milestone") + ""}</span></div>{[['01', 'Project specification', 'Draft scope and acceptance criteria are included.'], ['02', 'Validate the AI', 'Test real garment quality, latency and cost.'], ['03', 'Run the foundation', 'React workspace and Laravel API setup package.']].map(([n, title, desc]) => <button className="task" key={n} onClick={() => navigate(n === '01' ? 'Build roadmap' : n === '02' ? 'AI validation' : 'Setup guide')}><span>{n}</span><div><strong>{tr(title)}</strong><p>{tr(desc)}</p></div><span className="task-arrow" aria-hidden="true">→</span></button>)}</section><section className="panel scope"><p className="eyebrow">{"" + tr("OUR PRODUCT PRINCIPLES") + ""}</p><h3>{"" + tr("Built for every shop.") + ""}<br />{"" + tr("Private for every customer.") + ""}</h3><ul><li>{"" + tr("Isolated businesses, branches and staff") + ""}</li><li>{"" + tr("Credits reserved before generation") + ""}</li><li>{"" + tr("Consent, expiring results and photo deletion") + ""}</li><li>{"" + tr("Tamil, Sinhala and English in product scope") + ""}</li></ul><div className="scope-note">{"" + tr("External website and POS integrations are deferred.") + ""}</div></section></div></>}
 {page === 'Build roadmap' && <section className="panel"><div className="filters"><input aria-label={tr("Search modules")} placeholder={tr("Search modules\u2026")} value={query} onChange={e => setQuery(e.target.value)} /><select aria-label={tr("Filter phase")} value={phase} onChange={e => setPhase(e.target.value)}>{['All phases', 'Foundation', 'Catalogue & AI', 'Customer experience', 'Commercial & launch'].map(p => <option key={p} value={p}>{tr(p)}</option>)}</select></div><div className="table-wrap" tabIndex={0} role="region" aria-label={tr("Data table, scroll horizontally to see all columns")}><table><thead><tr><th>{"" + tr("ORDER") + ""}</th><th>{"" + tr("MODULE") + ""}</th><th>{"" + tr("PHASE") + ""}</th><th>{"" + tr("STATUS") + ""}</th></tr></thead><tbody>{roadmap.filter(m => (m.name+' '+tr(m.name)).toLowerCase().includes(query.toLowerCase()) && (phase === 'All phases' || m.phase === phase)).map(m => <tr key={m.id}><td>{String(m.id).padStart(2, '0')}</td><td><strong>{tr(m.name)}</strong></td><td>{tr(m.phase)}</td><td><span className={'badge ' + (m.status === 'Planned' ? 'neutral' : '')}>{tr(m.status)}</span></td></tr>)}</tbody></table>{!roadmap.some(m => (m.name+' '+tr(m.name)).toLowerCase().includes(query.toLowerCase()) && (phase === 'All phases' || m.phase === phase)) && <p className="empty">{"" + tr("No matching modules.") + ""}</p>}</div><p className="footnote">{"" + tr("Statuses describe the source package. Draft and in-progress items still need acceptance checks; no production modules are marked complete.") + ""}</p></section>}
 {page === 'AI validation' && !activeBusiness && <div className="notice">{"" + tr("Select an active workspace in My workspace before opening its local validation log.") + ""}</div>}
 {page === 'AI validation' && activeBusiness && <><div className="notice"><strong>{"" + tr("Manual validation log") + ""}</strong>{" " + tr("Run trials with an external provider, then enter measurements here. This workspace does not generate images. Use anonymous sample codes; keep customer photos out of this log.") + ""}</div><div className="stats"><Stat label={tr("TRIALS RECORDED")} value={summary.count} note={tr("Local to this workspace / browser")} /><Stat label={tr("AVERAGE LATENCY")} value={summary.averageSeconds === null ? '—' : summary.averageSeconds.toFixed(1) + 's'} note={tr("Measured processing time")} /><Stat label={tr("AVERAGE COST")} value={summary.averageCost === null ? '—' : '$' + summary.averageCost.toFixed(4)} note={tr("USD per recorded attempt")} /><Stat label={tr("ACCEPTED OUTPUTS")} value={summary.passRate === null ? '—' : summary.passRate.toFixed(0) + '%'} note={tr("Reviewer acceptance")} /></div><section className="panel"><div className="panel-heading"><h3>{"" + tr("Record a real trial") + ""}</h3><span className="badge neutral">{"" + tr("No customer photos stored") + ""}</span></div><form onSubmit={saveTrial} noValidate><div className="form-grid">{field('provider', 'Provider')}{field('model', 'Model / version')}{field('sample', 'Anonymous sample code')}<label>{"" + tr("Garment category") + ""}<select value={form.category} onChange={e => setForm({
                    ...form,
                    category: e.target.value
                  })}>{['Tops', 'Dresses', 'Trousers', 'Sarees', 'Other'].map(c => <option key={c} value={c}>{tr(c)}</option>)}</select></label>{field('seconds', 'Processing time (seconds)', 'number')}{field('cost', 'Provider cost (USD)', 'number')}{['identity', 'garment'].map(key => <label key={key}>{key === 'identity' ? tr("Identity preservation") : tr("Garment accuracy")}<select value={form[key]} aria-invalid={!!errors[key]} onChange={e => setForm({
                    ...form,
                    [key]: e.target.value
                  })}><option value="">{"" + tr("Select a score") + ""}</option>{[1, 2, 3, 4, 5].map(n => <option key={n} value={n}>{n} / 5</option>)}</select>{errors[key] && <small className="error">{tr(errors[key])}</small>}</label>)}</div><label className="notes">{"" + tr("Review notes") + ""}<textarea maxLength={2000} value={form.notes} placeholder={tr("Pattern, colour, garment drape, face quality\u2026")} onChange={e => setForm({
                  ...form,
                  notes: e.target.value
                })} /></label><div className="form-footer"><label className="checkbox"><input type="checkbox" checked={form.accepted} onChange={e => setForm({
                    ...form,
                    accepted: e.target.checked
                  })} />{"" + tr("Reviewer accepts this result") + ""}</label><button className="primary" type="submit">{"" + tr("Save measurement +") + ""}</button></div></form></section>{message && <p role="status" className="notice">{tr(message)}</p>}<section className="panel"><div className="panel-heading"><h3>{"" + tr("Trial history") + ""}</h3><button className="secondary" onClick={exportTrials} disabled={!trials.length}>{"" + tr("Export JSON \u2193") + ""}</button></div>{!trials.length ? <div className="empty">{"" + tr("No measurements yet. Start with one garment and a consented sample.") + ""}</div> : <div className="table-wrap" tabIndex={0} role="region" aria-label={tr("Data table, scroll horizontally to see all columns")}><table><thead><tr><th>{"" + tr("SAMPLE / PROVIDER") + ""}</th><th>{"" + tr("CATEGORY") + ""}</th><th>{"" + tr("TIME") + ""}</th><th>{"" + tr("COST") + ""}</th><th>{"" + tr("REVIEW") + ""}</th><th>{"" + tr("ACTION") + ""}</th></tr></thead><tbody>{trials.map(t => <tr key={t.id}><td><strong>{t.sample}</strong><small>{t.provider} / {t.model}</small>{t.notes && <small>{t.notes}</small>}</td><td>{tr(t.category)}</td><td>{t.seconds}{"" + tr("s") + ""}</td><td>${Number(t.cost).toFixed(4)}</td><td><span className={'badge ' + (t.accepted ? '' : 'neutral')}>{t.accepted ? tr("Accepted") : tr("Needs work")}</span><small>{"" + tr("Identity") + " "}{t.identity}{"" + tr("/5 \xB7 Garment") + " "}{t.garment}/5</small></td><td><button className="text-button" onClick={() => remove(t.id)} aria-label={tr('Delete trial {0}',[t.sample])}>{"" + tr("Delete") + ""}</button></td></tr>)}</tbody></table></div>}</section></>}
 {page === 'Setup guide' && <><div className="notice">{"" + tr("This is a source development package. Authentication and workspace membership checks are implemented. Billing and live try-on are upcoming modules.") + ""}</div><div className="two-columns"><section className="panel"><h3>{"" + tr("Windows quick start") + ""}</h3><ol className="setup-list"><li><strong>{"" + tr("Install prerequisites") + ""}</strong><p>{"" + tr("PHP 8.3+, Composer 2, Node.js 22.12+ and MySQL 8. Check SETUP-WINDOWS.md for exact commands.") + ""}</p></li><li><strong>{"" + tr("Create the Laravel API") + ""}</strong><pre>{"" + tr("npm run setup:api") + ""}</pre><p>{"" + tr("For a fresh installation only. Existing projects must not rerun setup:api.") + ""}</p></li><li><strong>{"" + tr("Start the API") + ""}</strong><pre>{"" + tr("cd apps/api") + ""}<br />{"" + tr("php artisan serve") + ""}</pre></li><li><strong>{"" + tr("Start React in another terminal") + ""}</strong><pre>{"" + tr("cd apps/web") + ""}<br />{"" + tr("npm ci") + ""}<br />{"" + tr("npm run dev") + ""}</pre></li></ol></section><section className="panel"><p className="eyebrow">{"" + tr("CONNECTION CHECK") + ""}</p><h3>{"" + tr("Is the API running?") + ""}</h3><p className="muted">{"" + tr("In local development, Vite forwards /api requests to Laravel on port 8000.") + ""}</p><div className="connection" role="status">{tr(api)}</div><button className="primary" disabled={checking} onClick={checkApi}>{checking ? tr("Checking\u2026") : tr("Check API connection")}</button><hr /><h3>{"" + tr("Before the next module") + ""}</h3><ul className="simple-list"><li>{"" + tr("Read the scope and architecture documents") + ""}</li><li>{"" + tr("Confirm PHP and database connectivity") + ""}</li><li>{"" + tr("Collect consented garment validation samples") + ""}</li><li>{"" + tr("Record results for each candidate provider") + ""}</li></ul></section></div></>}
 <footer><span>{"" + tr("AI Mirror") + " "}<b>·</b>{" " + tr("Project foundation") + ""}</span><span>{"" + tr("v0.1 / Development only") + ""}</span></footer></main></div></div>;
}
function Stat({
  label,
  value,
  note
}) {
  useLocale();
  return <div className="stat"><span>{tr(label)}</span><strong>{tr(value)}</strong><small>{tr(note)}</small></div>;
}
createRoot(document.getElementById('root')).render(<React.StrictMode><AccountShell render={account => <App account={account} />} /></React.StrictMode>);

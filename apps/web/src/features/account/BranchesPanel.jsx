import { tr, useLocale, localeTag, LanguageSwitcher } from "../../i18n/react";
import React, { useEffect, useRef, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountShell';
import { DAYS, branchForm, branchPayload } from './branch-hours.mjs';
import './branches.css';
const roles = {
  branch_manager: 'Branch Manager',
  sales_staff: 'Sales Staff'
};
export default function BranchesPanel({
  business,
  onClose
}) {
  useLocale();
  const dialog = useRef(null),
    editorRef = useRef(null),
    listRequest = useRef(0),
    candidateRequest = useRef(0);
  const [data, setData] = useState(null),
    [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(null),
    [notice, setNotice] = useState(''),
    [q, setQ] = useState(''),
    [status, setStatus] = useState('all'),
    [mode, setMode] = useState(null),
    [current, setCurrent] = useState(null),
    [form, setForm] = useState(null),
    [candidateQ, setCandidateQ] = useState(''),
    [candidateBusy, setCandidateBusy] = useState(false),
    [candidates, setCandidates] = useState(null),
    [selected, setSelected] = useState([]),
    [known, setKnown] = useState({});
  useEffect(() => {
    const d = dialog.current;
    d.showModal();
    return () => {
      d.close();
      listRequest.current++;
      candidateRequest.current++;
    };
  }, []);
  async function load(page = 1) {
    const request = ++listRequest.current;
    setLoading(true);
    setError(null);
    try {
      const result = await api(`/businesses/${business.id}/branches?` + new URLSearchParams({
        page,
        q,
        status
      }));
      if (request !== listRequest.current) return;
      setData(result);
    } catch (e) {
      if (request === listRequest.current) {
        setError(e);
        setData(null);
      }
    } finally {
      if (request === listRequest.current) setLoading(false);
    }
  }
  useEffect(() => {
    const t = setTimeout(() => load(1), q ? 250 : 0);
    return () => clearTimeout(t);
  }, [q, status]);
  useEffect(() => {
    if (mode) editorRef.current?.scrollIntoView({
      block: 'start'
    });
  }, [mode, current?.id]);
  async function loadCandidates(page = 1) {
    const request = ++candidateRequest.current;
    setCandidateBusy(true);
    try {
      const d = await api(`/businesses/${business.id}/branch-candidates?` + new URLSearchParams({
        q: candidateQ,
        page
      }));
      if (request !== candidateRequest.current) return;
      setCandidates(d);
      setKnown(prev => ({
        ...prev,
        ...Object.fromEntries(d.members.map(m => [m.id, m]))
      }));
    } catch (e) {
      if (request === candidateRequest.current) {
        setError(e);
        setCandidates(null);
      }
    } finally {
      if (request === candidateRequest.current) setCandidateBusy(false);
    }
  }
  useEffect(() => {
    if (mode !== 'team') return;
    const t = setTimeout(() => loadCandidates(1), candidateQ ? 250 : 0);
    return () => {
      clearTimeout(t);
      candidateRequest.current++;
    };
  }, [mode, candidateQ, current?.id]);
  function create() {
    setCurrent(null);
    setForm(branchForm({}, data.business.timezone));
    setMode('details');
    setNotice('');
    setError(null);
  }
  async function open(id, nextMode = 'details') {
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const d = await api(`/businesses/${business.id}/branches/${id}`);
      setCurrent(d.branch);
      setForm(branchForm(d.branch));
      setMode(nextMode);
      if (nextMode === 'team') {
        setSelected(d.branch.assignments.map(m => m.id));
        setKnown(Object.fromEntries(d.branch.assignments.map(m => [m.id, m])));
        setCandidates(null);
        setCandidateQ('');
      }
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function save(event) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const base = `/businesses/${business.id}/branches`;
      const body = branchPayload(form, !current || current.can_manage, current?.version);
      const d = await api(base + (current ? '/' + current.id : ''), {
        method: current ? 'PATCH' : 'POST',
        body
      });
      setCurrent(d.branch);
      setForm(branchForm(d.branch));
      setNotice(current ? 'Branch details saved.' : 'Branch created. Use Manage team to assign managers and staff.');
      await load(data?.page || 1);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function saveTeam(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const d = await api(`/businesses/${business.id}/branches/${current.id}/assignments`, {
        method: 'PUT',
        body: {
          version: current.version,
          user_ids: selected
        }
      });
      setCurrent(d.branch);
      setSelected(d.branch.assignments.map(m => m.id));
      setNotice('Branch assignments saved.');
      await load(data?.page || 1);
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  function toggle(id) {
    setSelected(prev => prev.includes(id) ? prev.filter(v => v !== id) : [...prev, id]);
  }
  const editable = mode === 'details' && (!current ? data?.can_manage : current.can_edit);
  function field(key, label, props = {}) {
    return <label key={key}>{tr(label)}<input {...props} value={form[key]} disabled={busy || !editable} onChange={e => setForm({
        ...form,
        [key]: e.target.value
      })} /></label>;
  }
  const pager = (page, last, callback) => <div className="branch-pagination"><button className="secondary" disabled={busy || loading || page <= 1} onClick={() => callback(page - 1)}>{"" + tr("\u2190 Previous") + ""}</button><span>{"" + tr("Page") + " "}{tr(page)}{" " + tr("of") + " "}{last}</span><button className="secondary" disabled={busy || loading || page >= last} onClick={() => callback(page + 1)}>{"" + tr("Next \u2192") + ""}</button></div>;
  return <dialog ref={dialog} className="branches-dialog" aria-labelledby="branches-title" onCancel={e => {
    e.preventDefault();
    if (!busy) onClose();
  }}><div className="branches-heading"><LanguageSwitcher /><div><p className="eyebrow">{"" + tr("BUSINESS LOCATIONS") + ""}</p><h2 id="branches-title">{"" + tr("Branches") + ""}</h2><p>{business.name}</p></div><button className="secondary" disabled={busy} onClick={onClose}>{"" + tr("Close \xD7") + ""}</button></div><div className="branches-content"><ErrorBox error={error} />{notice && <div className="account-notice" role="status">{tr(notice)}</div>}<div className="branches-toolbar"><div><h3>{data?.can_manage ? tr("Manage your shop locations") : tr("Your assigned branches")}</h3><p>{"" + tr("Branches belong to this business. A separate workspace is a separate business.") + ""}</p></div>{data?.can_manage && <button className="primary" disabled={busy} onClick={create}>{"" + tr("+ New branch") + ""}</button>}</div><div className="branch-filters"><label>{"" + tr("Search branches") + ""}<input disabled={busy} placeholder={tr("Branch name or code\u2026")} value={q} onChange={e => setQ(e.target.value)} maxLength={100} /></label>{data?.can_manage && <label>{"" + tr("Status") + ""}<select disabled={busy} value={status} onChange={e => setStatus(e.target.value)}><option value="all">{"" + tr("All branches") + ""}</option><option value="active">{"" + tr("Active") + ""}</option><option value="inactive">{"" + tr("Inactive") + ""}</option></select></label>}</div>{loading ? <p role="status">{"" + tr("Loading branches\u2026") + ""}</p> : data ? <><div className="branches-count">{data.total}{" " + tr("accessible") + " "}{data.total === 1 ? tr("branch") : tr("branches")}</div>{!data.branches.length ? <div className="branch-empty">{q ? tr("No branches match this search.") : data.can_manage ? tr("No branches yet. Add your first shop location.") : tr("No active branches are assigned to you. Ask your Owner or Admin to assign a branch.")}</div> : <div className="branches-grid">{data.branches.map(b => <article className="branch-card" key={b.id}><div className="branch-card-top"><span className="branch-code">{b.code}</span><span className={'badge ' + (b.status === 'active' ? '' : 'neutral')}>{b.status === 'active' ? tr("Active") : tr("Inactive")}</span></div><h3>{b.name}</h3><p>{b.address}</p><dl><div><dt>{"" + tr("Timezone") + ""}</dt><dd>{b.timezone}</dd></div><div><dt>{"" + tr("Managers") + ""}</dt><dd>{b.manager_names.length ? b.manager_names.join(', ') : tr("Not assigned")}</dd></div><div><dt>{"" + tr("Assigned team") + ""}</dt><dd>{b.assigned_count}</dd></div></dl><div className="branch-card-actions"><button className="secondary" disabled={busy} onClick={() => open(b.id)}>{b.can_edit ? tr("Edit details & hours") : tr("View details & hours")}</button>{b.can_manage && <button className="primary" disabled={busy} onClick={() => open(b.id, 'team')}>{"" + tr("Manage team") + ""}</button>}</div></article>)}</div>}{pager(data.page, data.last_page, load)}</> : <button className="secondary" onClick={() => load()}>{"" + tr("Retry loading branches") + ""}</button>}
 {mode && form && <section className="branch-editor" ref={editorRef}><div className="panel-heading"><div><p className="eyebrow">{mode === 'team' ? tr("BRANCH ASSIGNMENTS") : tr("BRANCH DETAILS")}</p><h3>{mode === 'team' ? tr("Team \xB7 {0}", [current.name]) : current ? current.name : tr("Create a branch")}</h3></div><div className="branch-editor-actions">{current && <button className="secondary" disabled={busy} onClick={() => open(current.id, mode)}>{"" + tr("Reload saved") + ""}</button>}<button className="text-button" disabled={busy} onClick={() => {
              setMode(null);
              setCurrent(null);
              setError(null);
            }}>{"" + tr("Close editor") + ""}</button></div></div>
 {mode === 'details' ? <form onSubmit={save}>{!editable && <p className="notice">{"" + tr("You have read-only access to this branch.") + ""}</p>}<div className="branch-fields">{(!current || current.can_manage) && <>{field('name', 'Branch name', {
                required: true,
                maxLength: 120
              })}{field('code', 'Branch code', {
                required: true,
                maxLength: 24,
                placeholder: 'COLOMBO-01',
                pattern: '[A-Za-z0-9][A-Za-z0-9_-]*'
              })}<label>{"" + tr("Status") + ""}<select disabled={busy || !editable} value={form.status} onChange={e => setForm({
                  ...form,
                  status: e.target.value
                })}><option value="active">{"" + tr("Active") + ""}</option><option value="inactive">{"" + tr("Inactive") + ""}</option></select></label></>}{field('timezone', 'Branch timezone', {
              required: true
            })}{field('phone', 'Contact phone — optional', {
              type: 'tel',
              maxLength: 32,
              placeholder: '+94 77 123 4567'
            })}{field('email', 'Contact email — optional', {
              type: 'email',
              maxLength: 254
            })}</div><label className="branch-address">{"" + tr("Branch address") + ""}<textarea required maxLength={500} value={form.address} disabled={busy || !editable} onChange={e => setForm({
              ...form,
              address: e.target.value
            })} /></label><section className="branch-hours"><h3>{"" + tr("Weekly opening hours") + ""}</h3><p>{"" + tr("Times use this branch\u2019s timezone. One daytime interval per day; overnight opening and holiday exceptions will come later.") + ""}</p><div className="branch-hours-grid">{DAYS.map(([key, label]) => {
                const day = form.opening_hours[key];
                const change = changes => setForm({
                  ...form,
                  opening_hours: {
                    ...form.opening_hours,
                    [key]: {
                      ...day,
                      ...changes
                    }
                  }
                });
                return <div className="branch-day" key={key}><strong>{tr(label)}</strong><label className="branch-closed"><input type="checkbox" checked={day.closed} disabled={busy || !editable} onChange={e => change({
                      closed: e.target.checked,
                      opens: e.target.checked ? null : day.opens || '09:00',
                      closes: e.target.checked ? null : day.closes || '18:00'
                    })} />{"" + tr("Closed") + ""}</label><label>{"" + tr("Opens") + ""}<input type="time" step="60" required={!day.closed} disabled={busy || !editable || day.closed} value={day.opens || ''} onChange={e => change({
                      opens: e.target.value
                    })} /></label><label>{"" + tr("Closes") + ""}<input type="time" step="60" required={!day.closed} disabled={busy || !editable || day.closed} value={day.closes || ''} onChange={e => change({
                      closes: e.target.value
                    })} /></label></div>;
              })}</div></section>{current?.assignments && <p className="footnote">{"" + tr("Assigned team:") + " "}{current.assignments.length ? current.assignments.map(m => `${m.name} (${tr(roles[m.role] || m.role)})`).join(', ') : tr("Not assigned")}</p>}{editable && <div className="branch-save"><button className="primary" disabled={busy}>{busy ? tr("Saving\u2026") : current ? tr("Save branch changes") : tr("Create branch")}</button>{current?.can_manage && <span>{"" + tr("Inactive branches are hidden from assigned managers and sales staff.") + ""}</span>}</div>}</form> : <form onSubmit={saveTeam}><p className="notice">{"" + tr("Select active, verified Branch Managers and Sales Staff from this business. Owners and Admins already have access to every branch. Save applies the complete selection.") + ""}</p><label>{"" + tr("Find team members") + ""}<input disabled={busy} placeholder={tr("Search name or email\u2026")} value={candidateQ} maxLength={100} onChange={e => setCandidateQ(e.target.value)} /></label><div className="branch-selected"><strong>{selected.length}{" " + tr("selected") + ""}</strong>{selected.map(id => <button key={id} className="branch-member-chip" type="button" disabled={busy} onClick={() => toggle(id)} aria-label={tr('Remove {0} from selection',[known[id]?.name || tr('Member')])}>{known[id]?.name || tr("Member")} ×</button>)}</div>{candidates ? <><div className="branch-candidates">{!candidates.members.length ? <p>{"" + tr("No eligible members match. Grant business access under Roles & access first.") + ""}</p> : candidates.members.map(m => <label className="branch-candidate" key={m.id}><input type="checkbox" checked={selected.includes(m.id)} disabled={busy} onChange={() => toggle(m.id)} /><span><strong>{m.name}</strong><small>{m.email}</small></span><span className="badge neutral">{tr(roles[m.role])}</span></label>)}</div>{pager(candidates.page, candidates.last_page, loadCandidates)}</> : candidateBusy ? <p role="status">{"" + tr("Loading eligible members\u2026") + ""}</p> : <button className="secondary" type="button" onClick={() => loadCandidates(1)}>{"" + tr("Retry loading team options") + ""}</button>}<div className="branch-save"><button className="primary" disabled={busy || !candidates}>{busy ? tr("Saving\u2026") : tr("Save branch assignments")}</button><span>{"" + tr("Changing a business role or revoking business access clears existing branch assignments.") + ""}</span></div></form>}
 </section>}</div></dialog>;
}

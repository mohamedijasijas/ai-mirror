import { tr, useLocale, localeTag, LanguageSwitcher } from "../../i18n/react";
import React, { useEffect, useRef, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountMessages';
import './staff-invitations.css';
const roles = {
  admin: 'Admin',
  branch_manager: 'Branch Manager',
  sales_staff: 'Sales Staff'
};
export default function StaffInvitationsPanel({
  business,
  onClose
}) {
  useLocale();
  const dialog = useRef(null),
    branchRequest = useRef(0),
    listRequest = useRef(0);
  const [list, setList] = useState(null),
    [branches, setBranches] = useState(null),
    [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(null),
    [notice, setNotice] = useState(''),
    [email, setEmail] = useState(''),
    [role, setRole] = useState('sales_staff'),
    [selected, setSelected] = useState([]),
    [known, setKnown] = useState({}),
    [branchQ, setBranchQ] = useState(''),
    [q, setQ] = useState(''),
    [latestUrl, setLatestUrl] = useState('');
  useEffect(() => {
    const d = dialog.current;
    d.showModal();
    return () => {
      d.close();
      branchRequest.current++;
      listRequest.current++;
    };
  }, []);
  async function load(page = 1) {
    const id = ++listRequest.current;
    setLoading(true);
    try {
      const data = await api(`/businesses/${business.id}/staff-invitations?` + new URLSearchParams({
        page,
        q
      }));
      if (id === listRequest.current) setList(data);
    } catch (e) {
      if (id === listRequest.current) {
        setError(e);
        setList(null);
      }
    } finally {
      if (id === listRequest.current) setLoading(false);
    }
  }
  async function loadBranches(page = 1) {
    const id = ++branchRequest.current;
    try {
      const data = await api(`/businesses/${business.id}/branches?` + new URLSearchParams({
        page,
        q: branchQ,
        status: 'active'
      }));
      if (id === branchRequest.current) {
        setBranches(data);
        setKnown(prev => ({
          ...prev,
          ...Object.fromEntries(data.branches.map(b => [b.id, b.name]))
        }));
      }
    } catch (e) {
      if (id === branchRequest.current) setError(e);
    }
  }
  useEffect(() => {
    const t = setTimeout(() => load(1), q ? 250 : 0);
    return () => clearTimeout(t);
  }, [q]);
  useEffect(() => {
    const t = setTimeout(() => loadBranches(1), branchQ ? 250 : 0);
    return () => {
      clearTimeout(t);
      branchRequest.current++;
    };
  }, [branchQ]);
  function toggle(id) {
    setSelected(prev => prev.includes(id) ? prev.filter(v => v !== id) : [...prev, id]);
  }
  function deliveryMessage(data) {
    return data.invitation.delivery_status === 'failed' ? 'Invitation created, but email submission failed. Check mail settings, then resend or share the private link.' : 'Invitation created. Email was submitted to your configured mail service.';
  }
  async function create(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    setLatestUrl('');
    try {
      const data = await api(`/businesses/${business.id}/staff-invitations`, {
        method: 'POST',
        body: {
          email,
          role,
          branch_ids: role === 'admin' ? [] : selected
        }
      });
      setLatestUrl(data.invite_url);
      setNotice(deliveryMessage(data));
      setEmail('');
      setSelected([]);
      await load(1);
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  async function action(invite, kind) {
    setBusy(true);
    setError(null);
    setNotice('');
    setLatestUrl('');
    try {
      const data = await api(`/businesses/${business.id}/staff-invitations/${invite.id}/${kind}`, {
        method: 'POST',
        body: {
          version: invite.version
        }
      });
      if (data.invite_url) setLatestUrl(data.invite_url);
      setNotice(kind === 'revoke' ? 'Invitation revoked. It cannot be used to join.' : data.invitation.delivery_status === 'failed' ? 'New link created, but email submission failed.' : 'New invitation link created. The old link no longer works.');
      await load(list?.page || 1);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function copy() {
    try {
      await navigator.clipboard.writeText(latestUrl);
      setNotice('Private invitation link copied. Share it only with the invited person.');
    } catch {
      setNotice('Copy is unavailable. Select the link below and copy it manually.');
    }
  }
  const pager = (page, last, callback) => <div className="staff-pagination"><button className="secondary" disabled={busy || page <= 1} onClick={() => callback(page - 1)}>{"" + tr("\u2190 Previous") + ""}</button><span>{"" + tr("Page") + " "}{tr(page)}{" " + tr("of") + " "}{last}</span><button className="secondary" disabled={busy || page >= last} onClick={() => callback(page + 1)}>{"" + tr("Next \u2192") + ""}</button></div>;
  return <dialog ref={dialog} className="staff-dialog" aria-labelledby="staff-title" onCancel={e => {
    e.preventDefault();
    if (!busy) onClose();
  }}><div className="staff-heading"><LanguageSwitcher /><div><p className="eyebrow">{"" + tr("GROW YOUR TEAM") + ""}</p><h2 id="staff-title">{"" + tr("Staff invitations") + ""}</h2><p>{business.name}</p></div><button className="secondary" disabled={busy} onClick={onClose}>{"" + tr("Close \xD7") + ""}</button></div><div className="staff-content"><ErrorBox error={error} />{notice && <div className="account-notice" role="status">{tr(notice)}</div>}{latestUrl && <section className="staff-link"><label>{"" + tr("Private invitation link") + ""}<input readOnly value={latestUrl} onFocus={e => e.target.select()} /></label><button className="secondary" onClick={copy}>{"" + tr("Copy link") + ""}</button><p>{"" + tr("The link is shown after create/resend only. Closing this dialog clears it; resend to generate a new one. It expires in seven days.") + ""}</p></section>}<section className="staff-invite-form"><h3>{"" + tr("Invite someone to your shop") + ""}</h3><p>{"" + tr("New staff can create an account without setting up a business. Existing account holders sign in and accept. The owner chooses their role and branches.") + ""}</p><form onSubmit={create}><div className="staff-form-grid"><label>{"" + tr("Staff email") + ""}<input type="email" required maxLength={254} value={email} disabled={busy} onChange={e => setEmail(e.target.value)} autoComplete="off" /></label><label>{"" + tr("Workspace role") + ""}<select value={role} disabled={busy} onChange={e => {
                setRole(e.target.value);
                if (e.target.value === 'admin') setSelected([]);
              }}>{Object.entries(roles).map(([key, label]) => <option key={key} value={key}>{tr(label)}</option>)}</select></label></div>{role === 'admin' ? <p className="notice">{"" + tr("Admins can access all business branches. They cannot invite staff or change member access.") + ""}</p> : <div className="staff-branches"><h4>{"" + tr("Assign branches") + " "}<span>{"" + tr("Optional") + ""}</span></h4><label>{"" + tr("Find active branches") + ""}<input disabled={busy} placeholder={tr("Search branch name or code\u2026")} value={branchQ} maxLength={100} onChange={e => setBranchQ(e.target.value)} /></label><div className="staff-chips"><strong>{selected.length}{" " + tr("selected") + ""}</strong>{selected.map(id => <button key={id} type="button" className="staff-chip" disabled={busy} onClick={() => toggle(id)}>{known[id] || tr("Branch")} ×</button>)}</div>{branches ? <><div className="staff-branch-options">{branches.branches.map(branch => <label key={branch.id}><input type="checkbox" disabled={busy} checked={selected.includes(branch.id)} onChange={() => toggle(branch.id)} /><span>{branch.name}<small>{branch.code}</small></span></label>)}{!branches.branches.length && <p>{"" + tr("No active branches match. You can assign branches after the staff member joins.") + ""}</p>}</div>{pager(branches.page, branches.last_page, loadBranches)}</> : <div><p>{"" + tr("Branches are loading or unavailable.") + ""}</p><button type="button" className="secondary" onClick={() => loadBranches(1)}>{"" + tr("Reload branches") + ""}</button></div>}</div>}<button className="primary" disabled={busy || !list}>{busy ? tr("Please wait\u2026") : tr("Create & email invitation \u2192")}</button><p className="footnote">{"" + tr("No membership is granted until the recipient accepts. Review existing members under Roles & access; use Branches to change assignments later.") + ""}</p></form></section><section className="staff-history"><div className="panel-heading"><h3>{"" + tr("Invitation history") + ""}</h3><button className="secondary" disabled={busy} onClick={() => load(list?.page || 1)}>{"" + tr("Reload list") + ""}</button></div><label>{"" + tr("Search invited email") + ""}<input value={q} disabled={busy} maxLength={100} onChange={e => setQ(e.target.value)} placeholder={tr("Email address\u2026")} /></label>{loading ? <p role="status">{"" + tr("Loading invitations\u2026") + ""}</p> : list ? <><div className="table-wrap" role="region" tabIndex={0} aria-label={tr("Staff invitation history")}><table><thead><tr><th>{"" + tr("EMAIL / ROLE") + ""}</th><th>{"" + tr("STATUS") + ""}</th><th>{"" + tr("EXPIRY") + ""}</th><th>{"" + tr("ACTIONS") + ""}</th></tr></thead><tbody>{list.invitations.map(invite => <tr key={invite.id}><td><strong>{invite.email}</strong><small>{tr(roles[invite.role])}</small></td><td><span className={'badge ' + (invite.status === 'pending' ? '' : 'neutral')}>{tr(invite.status)}</span><small>{invite.delivery_status === 'failed' ? tr("Email submission failed") : invite.delivery_status === 'submitted' ? tr("Email requested") : tr("Email pending")}</small></td><td>{new Date(invite.expires_at).toLocaleString(localeTag())}</td><td><div className="staff-actions">{['pending', 'expired'].includes(invite.status) && <><button className="secondary" disabled={busy} onClick={() => action(invite, 'resend')}>{"" + tr("Resend") + ""}</button><button className="text-button" disabled={busy} onClick={() => action(invite, 'revoke')}>{"" + tr("Revoke invite") + ""}</button></>}{invite.status === 'accepted' && <span>{"" + tr("Manage under Roles & access") + ""}</span>}</div></td></tr>)}</tbody></table>{!list.invitations.length && <p className="staff-empty">{"" + tr("No invitations yet.") + ""}</p>}</div>{pager(list.page, list.last_page, load)}</> : <button className="secondary" onClick={() => load()}>{"" + tr("Retry loading invitations") + ""}</button>}</section></div></dialog>;
}

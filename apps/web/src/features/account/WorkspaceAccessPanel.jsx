import { tr, useLocale, localeTag, LanguageSwitcher } from "../../i18n/react";
import React, { useEffect, useRef, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountShell';
import './workspace-access.css';
const labels = {
  owner: 'Owner',
  admin: 'Admin',
  branch_manager: 'Branch Manager',
  sales_staff: 'Sales Staff'
};
export default function WorkspaceAccessPanel({
  business,
  onClose,
  onChanged
}) {
  useLocale();
  const dialog = useRef(null),
    editor = useRef(null),
    roleInput = useRef(null);
  const [data, setData] = useState(null),
    [page, setPage] = useState(1),
    [loading, setLoading] = useState(true),
    [error, setError] = useState(null),
    [notice, setNotice] = useState(''),
    [busy, setBusy] = useState(false),
    [editing, setEditing] = useState(null),
    [editRole, setEditRole] = useState('sales_staff'),
    [editStatus, setEditStatus] = useState('active'),
    [email, setEmail] = useState(''),
    [newRole, setNewRole] = useState('sales_staff'),
    [events, setEvents] = useState(null),
    [eventPage, setEventPage] = useState(1);
  useEffect(() => {
    const d = dialog.current;
    d.showModal();
    return () => {
      d.close();
    };
  }, []);
  async function load(p = page) {
    setLoading(true);
    setError(null);
    setData(null);
    setEditing(null);
    try {
      const next = await api(`/businesses/${business.id}/access?page=${p}`);
      setData(next);
      setPage(next.members?.page || 1);
      if (next.permissions.includes('access_audit.view')) {
        setEvents(await api(`/businesses/${business.id}/access-events?page=1`));
        setEventPage(1);
      } else setEvents(null);
    } catch (e) {
      setError(e);
    } finally {
      setLoading(false);
    }
  }
  useEffect(() => {
    load(1);
  }, [business.id]);
  useEffect(() => {
    if (editing) {
      editor.current?.scrollIntoView({
        block: 'nearest'
      });
      roleInput.current?.focus();
    }
  }, [editing]);
  const canManage = data?.permissions.includes('members.manage');
  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const result = editing ? await api(`/businesses/${business.id}/members/${editing.id}`, {
        method: 'PATCH',
        body: {
          role: editRole,
          status: editStatus,
          version: editing.version
        }
      }) : await api(`/businesses/${business.id}/members`, {
        method: 'POST',
        body: {
          email,
          role: newRole
        }
      });
      setEmail('');
      setNewRole('sales_staff');
      setEditing(null);
      await load(page);
      onChanged();
      setNotice(result.message);
    } catch (err) {
      setError(err);
      if ([403, 404].includes(err.status)) {
        setData(null);
        setEditing(null);
        onChanged();
      }
    } finally {
      setBusy(false);
    }
  }
  async function changeEventPage(p) {
    setBusy(true);
    setError(null);
    try {
      setEvents(await api(`/businesses/${business.id}/access-events?page=${p}`));
      setEventPage(p);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  const pager = (p, last, callback) => <div className="access-pagination"><button className="secondary" disabled={loading || busy || p <= 1} onClick={() => callback(p - 1)}>{"" + tr("\u2190 Previous") + ""}</button><span>{"" + tr("Page") + " "}{tr(p)}{" " + tr("of") + " "}{last}</span><button className="secondary" disabled={loading || busy || p >= last} onClick={() => callback(p + 1)}>{"" + tr("Next \u2192") + ""}</button></div>;
  return <dialog ref={dialog} className="access-dialog" aria-labelledby="access-title" onCancel={e => {
    e.preventDefault();
    if (!busy) onClose();
  }}><div className="access-dialog-heading"><LanguageSwitcher /><div><p className="eyebrow">{"" + tr("WORKSPACE ACCESS") + ""}</p><h2 id="access-title">{"" + tr("Roles & permissions") + ""}</h2><p>{business.name}</p></div><button className="secondary" onClick={onClose} disabled={busy} aria-label={tr("Close roles and permissions")}>{"" + tr("Close \xD7") + ""}</button></div><div className="access-dialog-body"><ErrorBox error={error} />{notice && <div className="account-notice" role="status">{tr(notice)}</div>}{loading ? <p role="status">{"" + tr("Loading workspace permissions\u2026") + ""}</p> : data ? <><div className="access-summary"><span className="badge">{"" + tr("Your role:") + " "}{tr(labels[data.current_role] || data.current_role)}</span><p>{"" + tr("Permissions apply to this business only. An account may have a different role in another workspace.") + ""}</p></div><section className="access-section"><h3>{"" + tr("Role permissions") + ""}</h3><div className="table-wrap" tabIndex={0} role="region" aria-label={tr("Role permissions table")}><table className="access-matrix"><thead><tr><th>{"" + tr("PERMISSION") + ""}</th>{data.roles.map(role => <th key={role.key}>{tr(role.label)}</th>)}</tr></thead><tbody>{Object.entries(data.permission_labels).map(([key, label]) => <tr key={key}><td>{tr(label)}</td>{data.roles.map(role => <td key={role.key}>{role.permissions.includes(key) ? <span className="permission-yes">{"" + tr("Allowed") + ""}</span> : <span className="permission-no">—</span>}</td>)}</tr>)}</tbody></table></div><p className="footnote">{"" + tr("Branch Managers and Sales Staff see only their assigned active branches. Platform administrator roles are managed separately.") + ""}</p></section>
 {data.members && <section className="access-section"><div className="panel-heading"><h3>{"" + tr("Members") + " "}<span className="badge neutral">{data.members.total}</span></h3><button className="secondary" onClick={() => load(page)} disabled={busy}>{"" + tr("Reload list") + ""}</button></div><div className="table-wrap" role="region" tabIndex={0} aria-label={tr("Workspace members table")}><table><thead><tr><th>{"" + tr("MEMBER") + ""}</th><th>{"" + tr("ROLE") + ""}</th><th>{"" + tr("ACCESS") + ""}</th>{canManage && <th>{"" + tr("ACTION") + ""}</th>}</tr></thead><tbody>{data.members.data.map(member => <tr key={member.id}><td><strong>{member.name}</strong><small>{member.email}</small></td><td>{tr(labels[member.role] || member.role)}</td><td><span className={'badge ' + (member.status === 'active' ? '' : 'neutral')}>{member.status === 'active' ? tr("Active") : tr("Revoked")}</span></td>{canManage && <td>{member.role === 'owner' ? <span className="protected-label">{"" + tr("Owner protected") + ""}</span> : <button className="secondary" disabled={busy} onClick={() => {
                      setEditing(member);
                      setEditRole(member.role);
                      setEditStatus(member.status);
                      setNotice('');
                      setError(null);
                    }}>{"" + tr("Edit access") + ""}</button>}</td>}</tr>)}</tbody></table></div>{pager(page, data.members.last_page, load)}</section>}
 {canManage && <section className="access-section access-editor" ref={editor}><h3>{editing ? tr("Edit access \xB7 {0}", [editing.name]) : tr("Grant access to an existing account")}</h3><p className="muted">{editing ? tr("Revoking access removes this business from their workspaces. Their account and other businesses remain available. Changing a role or revoking access also clears branch assignments.") : tr("Enter the exact email of a registered, verified account. This grants access immediately. To invite a new staff account, use Invite staff on the business card.")}</p><form onSubmit={submit}><div className="access-form-grid">{!editing && <label>{"" + tr("Verified account email") + ""}<input type="email" required maxLength={254} value={email} onChange={e => setEmail(e.target.value)} autoComplete="off" /></label>}<label>{"" + tr("Role") + ""}<select ref={roleInput} value={editing ? editRole : newRole} onChange={e => editing ? setEditRole(e.target.value) : setNewRole(e.target.value)}>{['admin', 'branch_manager', 'sales_staff'].map(key => <option key={key} value={key}>{tr(labels[key])}</option>)}</select></label>{editing && <label>{"" + tr("Workspace access") + ""}<select value={editStatus} onChange={e => setEditStatus(e.target.value)}><option value="active">{"" + tr("Active") + ""}</option><option value="inactive">{"" + tr("Revoked") + ""}</option></select></label>}</div><div className="access-form-actions"><button className="primary" disabled={busy}>{busy ? tr("Saving\u2026") : editing ? tr("Save access changes") : tr("Grant workspace access")}</button>{editing && <button className="secondary" type="button" disabled={busy} onClick={() => setEditing(null)}>{"" + tr("Cancel edit") + ""}</button>}</div></form></section>}
 {!data.members && <p className="notice">{"" + tr("Your role can view its own permissions. Viewing or managing other members requires additional access.") + ""}</p>}
 {events && <section className="access-section"><h3>{"" + tr("Access change history") + ""}</h3>{events.events.length ? <ol className="access-history">{events.events.map(event => <li key={event.id}><strong>{event.action === 'invitation_accepted' ? tr("Invitation accepted") : event.action === 'access_granted' ? tr("Access granted") : tr("Access updated")}</strong><p>{event.target_name || tr("Deleted account")} · {event.before ? tr("{0} / {1} \u2192 ", [tr(labels[event.before.role] || event.before.role), event.before.status === 'active' ? tr('Active') : tr('Revoked')]) : ''}{tr(labels[event.after.role] || event.after.role)} / {event.after.status === 'active' ? tr("Active") : tr("Revoked")}</p><small>{"" + tr("By") + " "}{event.actor_name || tr("Deleted account")} · {new Date(event.created_at.replace(' ', 'T') + 'Z').toLocaleString(localeTag())}</small></li>)}</ol> : <p className="muted">{"" + tr("No access changes have been recorded yet.") + ""}</p>}{pager(eventPage, events.last_page, changeEventPage)}</section>}</> : <button className="secondary" onClick={() => load(page)}>{"" + tr("Retry loading permissions") + ""}</button>}</div></dialog>;
}

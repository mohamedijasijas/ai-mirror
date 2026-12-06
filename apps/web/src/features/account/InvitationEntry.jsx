import { tr, useLocale, localeTag, LanguageSwitcher } from "../../i18n/react";
import React, { useEffect, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountMessages';
import './staff-invitations.css';
export default function InvitationEntry({
  token,
  user,
  onUserChange,
  onComplete,
  onExit
}) {
  useLocale();
  const [invite, setInvite] = useState(null),
    [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(false),
    [mode, setMode] = useState('register'),
    [error, setError] = useState(null);
  async function load() {
    setLoading(true);
    setError(null);
    try {
      if (!/^[a-f0-9]{64}$/.test(token)) throw new Error('This invitation link is incomplete. Ask your shop owner for the full link.');
      const d = await api('/staff-invitations/preview', {
        method: 'POST',
        body: {
          token
        }
      });
      setInvite(d);
      setMode(d.account_exists ? 'login' : 'register');
    } catch (e) {
      setInvite(null);
      setError(e);
    } finally {
      setLoading(false);
    }
  }
  useEffect(() => {
    load();
  }, [token]);
  const mismatch = user && invite && user.email.toLowerCase() !== invite.email.toLowerCase();
  const blocked = invite?.branches.some(b => b.status !== 'active');
  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const fields = Object.fromEntries(new FormData(e.currentTarget));
    try {
      if (mode === 'login') {
        const d = await api('/auth/login', {
          method: 'POST',
          body: {
            email: invite.email,
            password: fields.password
          }
        });
        onUserChange(d.user);
      } else {
        const d = await api('/staff-invitations/register', {
          method: 'POST',
          body: {
            token,
            ...fields
          }
        });
        onComplete(d.user);
      }
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  async function accept() {
    setBusy(true);
    setError(null);
    try {
      const d = await api('/staff-invitations/accept', {
        method: 'POST',
        body: {
          token
        }
      });
      onComplete(d.user);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function logout() {
    setBusy(true);
    setError(null);
    try {
      await api('/auth/logout', {
        method: 'POST'
      });
      onUserChange(null);
      setMode('login');
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  return <div className="invite-entry"><LanguageSwitcher /><section className="invite-welcome"><a className="account-brand" href="/">{"" + tr("mirror") + ""}<span>.</span></a><p className="account-kicker">{"" + tr("YOU\u2019RE INVITED") + ""}</p><h1>{"" + tr("A place on") + ""}<br />{"" + tr("the team.") + ""}</h1><p>{"" + tr("Join your shop\u2019s workspace with the role and branch access your owner has chosen for you.") + ""}</p><div className="invite-promise">{"" + tr("One account. Your assigned shops.") + ""}<br />{"" + tr("No business setup needed to join.") + ""}</div></section><main className="invite-main"><div className="invite-card"><span className="account-step">{"" + tr("STAFF INVITATION") + ""}</span><h2>{loading ? tr("Opening your invitation\u2026") : invite ? tr("Join {0}", [invite.business_name]) : tr("Invitation unavailable")}</h2><ErrorBox error={error} />{loading ? <p role="status">{"" + tr("Checking invitation\u2026") + ""}</p> : invite ? <><dl className="invitation-summary"><div><dt>{"" + tr("Invited email") + ""}</dt><dd>{invite.email}</dd></div><div><dt>{"" + tr("Your role") + ""}</dt><dd>{tr(invite.role_label)}</dd></div><div><dt>{"" + tr("Branches") + ""}</dt><dd>{invite.role === 'admin' ? tr("All business branches") : invite.branches.length ? invite.branches.map(b => b.name).join(', ') : tr("The owner will assign branches later")}</dd></div><div><dt>{"" + tr("Expires") + ""}</dt><dd>{new Date(invite.expires_at).toLocaleString(localeTag())}</dd></div></dl>{blocked && <p className="account-error">{"" + tr("An invited branch is no longer active. Ask the owner for an updated invitation.") + ""}</p>}{mismatch ? <><p className="account-error">{"" + tr("You are signed in as") + " "}{user.email}{"" + tr(". This invitation is for a different email address.") + ""}</p><button className="primary" disabled={busy} onClick={logout}>{"" + tr("Sign out and use invited account") + ""}</button></> : user ? <><p className="account-description">{"" + tr("You are signed in as") + " "}{user.name}{"" + tr(". Accept to join this business with the access shown above.") + ""}</p><button className="primary invite-submit" disabled={busy || blocked} onClick={accept}>{busy ? tr("Joining\u2026") : tr("Accept invitation & join \u2192")}</button><button className="account-link" disabled={busy} onClick={logout}>{"" + tr("Use a different account") + ""}</button></> : <><div className="invite-mode" aria-label={tr("Choose account access")}><button className={mode === 'register' ? 'active' : ''} disabled={busy} onClick={() => {
                setMode('register');
                setError(null);
              }}>{"" + tr("New staff account") + ""}</button><button className={mode === 'login' ? 'active' : ''} disabled={busy} onClick={() => {
                setMode('login');
                setError(null);
              }}>{"" + tr("I have an account") + ""}</button></div><p className="account-description">{mode === 'register' ? tr("Create your personal staff account and join. Your invitation confirms the email above; no business will be created.") : tr("Sign in with the invited email, then review and accept this invitation.")}</p><form className="account-form" onSubmit={submit} key={mode}>{mode === 'register' && <label>{"" + tr("Your name") + ""}<input name="name" required maxLength={100} autoComplete="name" /></label>}<label>{"" + tr("Email") + ""}<input type="email" readOnly value={invite.email} autoComplete="email" /></label><label>{"" + tr("Password") + ""}<input name="password" type="password" required minLength={mode === 'register' ? 12 : 1} autoComplete={mode === 'register' ? 'new-password' : 'current-password'} /></label>{mode === 'register' && <><label>{"" + tr("Confirm password") + ""}<input name="password_confirmation" type="password" required minLength={12} autoComplete="new-password" /></label><p className="password-help">{"" + tr("At least 12 characters, including letters and numbers.") + ""}</p></>}<button className="primary invite-submit" disabled={busy || blocked}>{busy ? tr("Please wait\u2026") : mode === 'register' ? tr("Create staff account & join \u2192") : tr("Sign in to review invitation \u2192")}</button></form>{mode === 'login' && <p className="footnote"><a href="/?screen=forgot-password" target="_blank" rel="noopener noreferrer">{"" + tr("Reset password in another tab") + ""}</a>{"" + tr(", then return to this invitation.") + ""}</p>}</>}<p className="invite-security">{"" + tr("Only accept if you recognize this shop and expected the invitation. Keep this private link to yourself.") + ""}</p></> : <button className="secondary" onClick={load}>{"" + tr("Check link again") + ""}</button>}<button className="account-link invite-exit" disabled={busy} onClick={onExit}>{"" + tr("\u2190 Back to AI Mirror") + ""}</button></div></main></div>;
}

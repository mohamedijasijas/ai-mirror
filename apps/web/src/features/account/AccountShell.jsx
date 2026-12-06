import { tr, useLocale, localeTag, LanguageSwitcher } from "../../i18n/react";
import React, { useEffect, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountMessages';
import InvitationEntry from './InvitationEntry';
import './account.css';
const params = new URLSearchParams(window.location.search);
const initialScreen = params.get('screen') === 'reset-password' ? 'reset-password' : params.get('screen') === 'register' ? 'register' : params.get('screen') === 'forgot-password' ? 'forgot-password' : 'login';
export default function AccountShell({
  render
}) {
  useLocale();
  const [inviteMode, setInviteMode] = useState(params.get('screen') === 'invite');
  const [inviteToken] = useState(() => new URLSearchParams(window.location.hash.slice(1)).get('token') || '');
  const [user, setUser] = useState(null),
    [loading, setLoading] = useState(true),
    [screen, setScreen] = useState(initialScreen),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(null),
    [notice, setNotice] = useState('');
  async function refresh() {
    setError(null);
    setLoading(true);
    try {
      setUser((await api('/auth/me')).user);
    } catch (e) {
      if (e.status === 401) setUser(null);else setError(e);
    } finally {
      setLoading(false);
    }
  }
  useEffect(() => {
    let active = true;
    api('/auth/me').then(data => {
      if (active) setUser(data.user);
    }).catch(e => {
      if (active && e.status !== 401) setError(e);
    }).finally(() => {
      if (active) setLoading(false);
    });
    return () => {
      active = false;
    };
  }, []);
  function navigate(next) {
    setScreen(next);
    setError(null);
    setNotice('');
  }
  async function logout() {
    setBusy(true);
    setError(null);
    try {
      await api('/auth/logout', {
        method: 'POST'
      });
      setUser(null);
      setScreen('login');
      history.replaceState({}, '', location.pathname);
      setNotice('You have signed out.');
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function submit(event) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    try {
      if (screen === 'forgot-password') {
        const data = await api('/auth/forgot-password', {
          method: 'POST',
          body: fields
        });
        setNotice(data.message);
      } else if (screen === 'reset-password') {
        const data = await api('/auth/reset-password', {
          method: 'POST',
          body: {
            ...fields,
            token: params.get('token')
          }
        });
        history.replaceState({}, '', location.pathname);
        setScreen('login');
        setNotice(data.message);
      } else {
        const data = await api('/auth/' + screen, {
          method: 'POST',
          body: fields
        });
        setUser(data.user);
        if (data.verification_sent === false) setNotice('Account created. Verification email delivery failed. Check mail configuration, then resend.');
        history.replaceState({}, '', location.pathname);
      }
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function resend() {
    setBusy(true);
    setError(null);
    try {
      setNotice((await api('/auth/verification-notification', {
        method: 'POST'
      })).message);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  if (loading) return <div className="account-loading" role="status">{"" + tr("Connecting to your workspace\u2026") + ""}</div>;
  if (inviteMode) return <InvitationEntry token={inviteToken} user={user} onUserChange={setUser} onComplete={nextUser => {
    setUser(nextUser);
    setInviteMode(false);
    history.replaceState({}, '', location.pathname);
  }} onExit={() => {
    setInviteMode(false);
    history.replaceState({}, '', location.pathname);
  }} />;
  if (user?.email_verified_at) return <><ErrorBox error={error} />{render({
      user,
      refresh,
      logout,
      busy,
      setUser
    })}</>;
  const verify = !!user;
  const title = verify ? 'Check your inbox.' : screen === 'register' ? 'Create your shop owner account.' : screen === 'forgot-password' ? 'Forgot your password?' : screen === 'reset-password' ? 'Choose a new password.' : 'Welcome back.';
  return <div className="account-page"><LanguageSwitcher /><section className="account-story"><a className="account-brand" href="/">{"" + tr("mirror") + ""}<span>.</span></a><span className="account-kicker">{"" + tr("THE FITTING ROOM, REIMAGINED") + ""}</span><h1>{"" + tr("Your shop.") + ""}<br />{"" + tr("Their next") + ""}<br /><em>{"" + tr("favourite look.") + ""}</em></h1><p>{"" + tr("A workspace for your clothing business, your team and the customer experiences you create.") + ""}</p><div className="account-promise">{"" + tr("Independent shops. Private sessions.") + ""}<br />{"" + tr("One thoughtfully built platform.") + ""}</div></section><main className="account-main"><div className="account-card"><span className="account-step">{verify ? tr("EMAIL VERIFICATION") : tr("AI MIRROR / SHOP ACCESS")}</span><h2>{tr(title)}</h2><p className="account-description">{verify ? tr("We sent a verification link to {0}. Open it in this browser to activate workspace access.", [user.email]) : screen === 'register' ? tr("Start with an owner account and your first business workspace.") : screen === 'forgot-password' ? tr("Enter your email and we will send instructions if an account exists.") : screen === 'reset-password' ? tr("Use at least 12 characters, including letters and numbers.") : tr("Sign in to your business or staff workspace.")}</p><ErrorBox error={error} />{notice && <div className="account-notice" role="status">{tr(notice)}</div>}
 {verify ? <div className="verify-actions"><button className="primary" disabled={busy} onClick={refresh}>{"" + tr("I have verified my email") + ""}</button><button className="secondary" disabled={busy} onClick={resend}>{"" + tr("Resend verification email") + ""}</button><button className="text-button" disabled={busy} onClick={logout}>{"" + tr("Sign out") + ""}</button><p>{"" + tr("If the link has expired, request a new email. Use the same browser where you registered.") + ""}</p></div> : <><form key={screen} onSubmit={submit} className="account-form">{screen === 'register' && <><label>{"" + tr("Your name") + ""}<input name="name" required maxLength={100} autoComplete="name" /></label><label>{"" + tr("Business name") + ""}<input name="business_name" required maxLength={120} autoComplete="organization" /></label></>}<label>{"" + tr("Email address") + ""}<input name="email" type="email" required maxLength={254} defaultValue={screen === 'reset-password' ? params.get('email') || '' : ''} autoComplete="email" /></label>{screen !== 'forgot-password' && <label>{"" + tr("Password") + ""}<input name="password" type="password" required minLength={screen === 'login' ? 1 : 12} autoComplete={screen === 'login' ? 'current-password' : 'new-password'} /></label>}{['register', 'reset-password'].includes(screen) && <><label>{"" + tr("Confirm password") + ""}<input name="password_confirmation" type="password" required minLength={12} autoComplete="new-password" /></label><p className="password-help">{"" + tr("At least 12 characters, including letters and numbers.") + ""}</p></>}{screen === 'login' && <button className="account-link" type="button" onClick={() => navigate('forgot-password')}>{"" + tr("Forgot password?") + ""}</button>}<button className="primary" type="submit" disabled={busy}>{busy ? tr("Please wait\u2026") : screen === 'login' ? tr("Sign in \u2192") : screen === 'register' ? tr("Create account \u2192") : screen === 'forgot-password' ? tr("Send reset instructions") : tr("Update password")}</button></form><div className="account-switch">{screen === 'login' ? <>{"" + tr("New to AI Mirror?") + " "}<button onClick={() => navigate('register')}>{"" + tr("Create an account") + ""}</button></> : <button onClick={() => navigate('login')}>{"" + tr("\u2190 Back to sign in") + ""}</button>}</div>{error?.status === 0 && <button className="secondary" onClick={refresh}>{"" + tr("Retry API connection") + ""}</button>}</>}
 </div><p className="account-local">{"" + tr("Development release \xB7 Live AI and billing are upcoming modules.") + ""}</p></main></div>;
}
export { ErrorBox };

import { tr, useLocale, localeTag, LanguageSwitcher } from "../../i18n/react";
import React, { useEffect, useRef, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountShell';
import { brandForeground, isBrandColour } from './brand-colours.mjs';
import './business-branding.css';
const currencies = ['LKR', 'USD', 'EUR', 'GBP', 'INR', 'AUD', 'AED'];
const languageNames = {
  en: 'English',
  ta: 'Tamil',
  si: 'Sinhala'
};
const initialForm = b => ({
  name: b.name || '',
  timezone: b.timezone || 'Asia/Colombo',
  currency: b.currency || 'LKR',
  country_code: b.country_code || 'LK',
  contact_email: b.contact_email || '',
  contact_phone: b.contact_phone || '',
  address: b.address || '',
  website_url: b.website_url || '',
  brand_primary: b.brand_primary || '#214B3A',
  brand_accent: b.brand_accent || '#C9D6B7',
  preferred_language: b.preferred_language || 'en'
});
export function BrandMark({
  business
}) {
  useLocale();
  const [failed, setFailed] = useState(false);
  useEffect(() => setFailed(false), [business.logo_url]);
  const colour = isBrandColour(business.brand_primary) ? business.brand_primary : '#214B3A';
  return <span className="business-initial brand-mark" style={{
    background: colour,
    color: brandForeground(colour)
  }}>{business.logo_url && !failed ? <img src={business.logo_url} alt="" onError={() => setFailed(true)} /> : business.name?.slice(0, 1).toUpperCase()}</span>;
}
export default function BusinessBrandingPanel({
  business,
  onClose,
  onChanged
}) {
  useLocale();
  const dialog = useRef(null),
    fileInput = useRef(null);
  const [data, setData] = useState(null),
    [form, setForm] = useState(null),
    [busy, setBusy] = useState(false),
    [loading, setLoading] = useState(true),
    [error, setError] = useState(null),
    [notice, setNotice] = useState(''),
    [file, setFile] = useState(null),
    [preview, setPreview] = useState(null);
  useEffect(() => {
    const d = dialog.current;
    d.showModal();
    return () => d.close();
  }, []);
  useEffect(() => {
    if (!file) {
      setPreview(null);
      return;
    }
    const url = URL.createObjectURL(file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);
  async function load() {
    setLoading(true);
    setError(null);
    try {
      const d = await api(`/businesses/${business.id}/branding`);
      setData(d);
      setForm(initialForm(d.business));
      setFile(null);
    } catch (e) {
      setError(e);
      setData(null);
    } finally {
      setLoading(false);
    }
  }
  useEffect(() => {
    load();
  }, [business.id]);
  const canEdit = !!data?.can_edit;
  const dirty = !!data && !!form && JSON.stringify(form) !== JSON.stringify(initialForm(data.business));
  async function mutate(path, method, body, preserveForm = false) {
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const d = await api(`/businesses/${business.id}/branding${path}`, {
        method,
        body
      });
      setData(d);
      if (!preserveForm) setForm(initialForm(d.business));
      setFile(null);
      if (fileInput.current) fileInput.current.value = '';
      onChanged();
      setNotice(path === '/complete' ? 'Business setup confirmed.' : path === '/logo' ? 'Logo updated.' : 'Business details and brand preferences saved.');
    } catch (e) {
      setError(e);
      if ([403, 404].includes(e.status)) {
        setData(null);
        onChanged();
      }
    } finally {
      setBusy(false);
    }
  }
  function save(e) {
    e.preventDefault();
    mutate('', 'PATCH', {
      ...form,
      version: data.business.version
    });
  }
  function chooseFile(e) {
    const next = e.target.files?.[0];
    setError(null);
    if (!next) {
      setFile(null);
      return;
    }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(next.type) || next.size > 2 * 1024 * 1024) {
      setError({
        message: 'Choose a PNG, JPG or WebP image up to 2 MB.'
      });
      e.target.value = '';
      setFile(null);
      return;
    }
    setFile(next);
  }
  function upload() {
    if (!file) return;
    const body = new FormData();
    body.set('version', data.business.version);
    body.set('logo', file);
    mutate('/logo', 'POST', body, true);
  }
  function field(key, label, options = {}) {
    return <label key={key}>{tr(label)}<input value={form[key]} onChange={e => setForm({
        ...form,
        [key]: e.target.value
      })} disabled={!canEdit || busy} {...options} /></label>;
  }
  const primary = form && isBrandColour(form.brand_primary) ? form.brand_primary : '#214B3A';
  const accent = form && isBrandColour(form.brand_accent) ? form.brand_accent : '#C9D6B7';
  return <dialog ref={dialog} className="branding-dialog" aria-labelledby="branding-title" onCancel={e => {
    e.preventDefault();
    if (!busy) onClose();
  }}><div className="branding-heading"><LanguageSwitcher /><div><p className="eyebrow">{"" + tr("BUSINESS SETUP") + ""}</p><h2 id="branding-title">{"" + tr("Shop details & branding") + ""}</h2><p>{business.name}</p></div><button className="secondary" disabled={busy} onClick={onClose}>{"" + tr("Close \xD7") + ""}</button></div><div className="branding-content"><ErrorBox error={error} />{notice && <div className="account-notice" role="status">{tr(notice)}</div>}{loading ? <p role="status">{"" + tr("Loading business setup\u2026") + ""}</p> : data && form ? <><section className="setup-progress"><div className="panel-heading"><h3>{data.progress.confirmed_at ? tr("Business setup complete") : tr("Finish your business setup")}</h3><strong>{data.progress.percent}%</strong></div><progress max="100" value={data.progress.percent} aria-label={tr("Business setup progress")} /><ol>{data.progress.checks.map((check, i) => <li key={check.key}><span className={check.complete ? 'done' : ''}>{check.complete ? '✓' : i + 1}</span>{tr(check.label)}</li>)}</ol><p>{"" + tr("Branches, products, staff invitations, payments and AI activation are separate setup stages in upcoming modules.") + ""}</p></section>
 {!canEdit && <p className="notice">{"" + tr("You can view this business setup. Only an Owner or Admin can change it.") + ""}</p>}
 <div className="branding-columns"><form onSubmit={save} className="branding-form"><section><p className="eyebrow">{"" + tr("01 / BUSINESS DETAILS") + ""}</p><h3>{"" + tr("How customers can reach you") + ""}</h3><div className="branding-fields">{field('name', 'Business name', {
                  required: true,
                  maxLength: 120
                })}<label>{"" + tr("Country") + ""}<select required value={form.country_code} disabled={!canEdit || busy} onChange={e => setForm({
                    ...form,
                    country_code: e.target.value
                  })}>{Object.entries(data.countries).map(([code, name]) => <option key={code} value={code}>{name}</option>)}</select></label>{field('contact_email', 'Business contact email', {
                  required: true,
                  type: 'email',
                  maxLength: 254
                })}{field('contact_phone', 'Business contact phone', {
                  required: true,
                  type: 'tel',
                  maxLength: 32,
                  placeholder: '+94 77 123 4567'
                })}{field('timezone', 'Timezone', {
                  required: true,
                  placeholder: 'Asia/Colombo'
                })}<label>{"" + tr("Currency") + ""}<select value={form.currency} disabled={!canEdit || busy} onChange={e => setForm({
                    ...form,
                    currency: e.target.value
                  })}>{currencies.map(c => <option key={c} value={c}>{c}</option>)}</select></label></div><label className="branding-address">{"" + tr("Business address") + " "}<span>{"" + tr("Optional") + ""}</span><textarea maxLength={500} disabled={!canEdit || busy} value={form.address} onChange={e => setForm({
                  ...form,
                  address: e.target.value
                })} /></label>{field('website_url', 'Website — optional', {
                type: 'url',
                maxLength: 500,
                placeholder: 'https://your-shop.example'
              })}</section>
 <section><p className="eyebrow">{"" + tr("02 / BRAND PREFERENCES") + ""}</p><h3>{"" + tr("Make the experience yours") + ""}</h3><div className="branding-fields">{['brand_primary', 'brand_accent'].map(key => <label key={key}>{key === 'brand_primary' ? tr("Primary colour") : tr("Accent colour")}<div className="brand-colour-control"><input aria-label={key === 'brand_primary' ? tr('Choose primary colour') : tr('Choose accent colour')} type="color" value={isBrandColour(form[key]) ? form[key] : '#000000'} disabled={!canEdit || busy} onChange={e => setForm({
                      ...form,
                      [key]: e.target.value.toUpperCase()
                    })} /><input aria-label={key === 'brand_primary' ? tr('Primary hex colour') : tr('Accent hex colour')} pattern="#[0-9A-Fa-f]{6}" required value={form[key]} disabled={!canEdit || busy} onChange={e => setForm({
                      ...form,
                      [key]: e.target.value
                    })} maxLength={7} /></div></label>)}<label>{"" + tr("Preferred customer language") + ""}<select value={form.preferred_language} disabled={!canEdit || busy} onChange={e => setForm({
                    ...form,
                    preferred_language: e.target.value
                  })}>{Object.entries(languageNames).map(([key, label]) => <option key={key} value={key}>{tr(label)}</option>)}</select></label></div><p className="footnote">{"" + tr("Customer language is saved for future customer screens. Dashboard language is selected separately.") + ""}</p></section>{canEdit && <div className="branding-save"><button type="submit" className="primary" disabled={busy}>{busy ? tr("Saving\u2026") : tr("Save details & preferences")}</button>{dirty && <span>{"" + tr("Unsaved changes") + ""}</span>}</div>}</form>
 <div className="branding-preview-column"><section className="branding-preview" style={{
              '--shop-primary': primary,
              '--shop-accent': accent
            }}><span className="preview-label">{"" + tr("BRAND PREVIEW") + ""}</span><div className="preview-shop-mark" style={{
                background: primary,
                color: brandForeground(primary)
              }}>{preview || data.business.logo_url ? <img src={preview || data.business.logo_url} alt={tr("Business logo preview")} /> : form.name.slice(0, 1).toUpperCase()}</div><h3>{form.name || tr("Your business")}</h3><p>{"" + tr("Find your next favourite look.") + ""}</p><div className="preview-outfit" aria-hidden="true"><span>✧</span></div><span className="preview-pill" style={{
                background: accent,
                color: brandForeground(accent)
              }}>{tr(languageNames[form.preferred_language])}{" " + tr("customer experience") + ""}</span><div className="preview-action" style={{
                background: primary,
                color: brandForeground(primary)
              }}>{"" + tr("Try a new look \u2192") + ""}</div><small>{"" + tr("Visual preview \xB7 AI generation is not active") + ""}</small></section>
 <section className="branding-logo"><h3>{"" + tr("Your business logo") + ""}</h3><p>{"" + tr("PNG, JPG or WebP \xB7 up to 2 MB.") + ""}<br />{"" + tr("32\u20134096 pixels on each side. Optional; initials are used when no logo is uploaded.") + ""}</p>{canEdit && <><label>{"" + tr("Choose logo") + ""}<input ref={fileInput} type="file" accept="image/png,image/jpeg,image/webp" onChange={chooseFile} disabled={busy} /></label><div className="logo-actions"><button className="secondary" onClick={upload} disabled={!file || busy}>{"" + tr("Upload logo") + ""}</button>{data.business.logo_url && <button className="text-button" disabled={busy} onClick={() => mutate('/logo', 'DELETE', {
                    version: data.business.version
                  }, true)}>{"" + tr("Remove logo") + ""}</button>}</div>{file && <small>{"" + tr("Selected:") + " "}{file.name}{"" + tr(". Upload to save this logo.") + ""}</small>}</>}</section></div></div>
 <section className="branding-confirm"><div><h3>{data.progress.confirmed_at ? tr("Setup confirmed") : tr("Review and confirm")}</h3><p>{data.progress.confirmed_at ? tr("Changes to these settings will require confirmation again.") : tr("Save your contact details and review brand preferences, then confirm this business setup.")}</p></div>{canEdit && <button className="primary" disabled={busy || dirty || !!file || !data.progress.ready_to_confirm || !!data.progress.confirmed_at} onClick={() => mutate('/complete', 'POST', {
            version: data.business.version
          })}>{data.progress.confirmed_at ? tr("Confirmed \u2713") : tr("Confirm business setup")}</button>}</section><button className="text-button branding-reload" disabled={busy} onClick={load}>{"" + tr("Reload saved settings") + ""}</button></> : <button className="secondary" onClick={load}>{"" + tr("Retry loading setup") + ""}</button>}</div></dialog>;
}

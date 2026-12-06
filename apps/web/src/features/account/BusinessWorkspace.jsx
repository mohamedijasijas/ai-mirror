import { tr, useLocale, localeTag } from "../../i18n/react";
import React, { useEffect, useState } from 'react';
import { api } from './api';
import { ErrorBox } from './AccountShell';
import WorkspaceAccessPanel from './WorkspaceAccessPanel';
import BusinessBrandingPanel, { BrandMark } from './BusinessBrandingPanel';
import BranchesPanel from './BranchesPanel';
import StaffInvitationsPanel from './StaffInvitationsPanel';
const PrivateMediaPanel=React.lazy(()=>import('../media/PrivateMediaPanel'));
const CreditWalletPanel=React.lazy(()=>import('../credits/CreditWalletPanel'));
const PlansPanel=React.lazy(()=>import('../plans/PlansPanel'));
const InventoryPanel=React.lazy(()=>import('../inventory/InventoryPanel'));
const CataloguePanel=React.lazy(()=>import('../catalogue/CataloguePanel'));
const defaults = {
  name: '',
  timezone: 'Asia/Colombo',
  currency: 'LKR'
};
export default function BusinessWorkspace({
  account
}) {
  useLocale();
  const [mediaBusiness,setMediaBusiness]=useState(null);
  const [creditBusiness,setCreditBusiness]=useState(null);
  const [plansBusiness,setPlansBusiness]=useState(null);
  const [inventoryBusiness,setInventoryBusiness]=useState(null);
  const [catalogueBusiness,setCatalogueBusiness]=useState(null);
  const [staffBusiness, setStaffBusiness] = useState(null);
  const [branchBusiness, setBranchBusiness] = useState(null);
  const [brandingBusiness, setBrandingBusiness] = useState(null);
  const [accessBusiness, setAccessBusiness] = useState(null);
  const [items, setItems] = useState([]),
    [selected, setSelected] = useState(null),
    [loading, setLoading] = useState(true),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(null),
    [notice, setNotice] = useState(''),
    [form, setForm] = useState(defaults),
    [editing, setEditing] = useState(null),
    [creating, setCreating] = useState(false),
    [name, setName] = useState(account.user.name);
  async function load() {
    setLoading(true);
    setError(null);
    try {
      const d = await api('/businesses');
      setItems(d.businesses);
      setSelected(d.selected_business_id);
      account.onBusinessSelected(d.selected_business_id);
    } catch (e) {
      setItems([]);
      setSelected(null);
      account.onBusinessSelected(null);
      setError(e);
    } finally {
      setLoading(false);
    }
  }
  useEffect(() => {
    load();
  }, []);
  async function choose(id) {
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const d = await api('/businesses/' + id + '/select', {
        method: 'POST'
      });
      setSelected(d.business.id);
      account.onBusinessSelected(d.business.id);
      setNotice({
        messageKey: "Switched to {0}.",
        values: [d.business.name]
      });
    } catch (e) {
      setSelected(null);
      account.onBusinessSelected(null);
      setError(e);
    } finally {
      setBusy(false);
    }
  }
  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      await api('/businesses' + (editing ? '/' + editing : ''), {
        method: editing ? 'PATCH' : 'POST',
        body: form
      });
      setCreating(false);
      setEditing(null);
      setForm(defaults);
      await load();
      setNotice(editing ? 'Workspace updated.' : 'Workspace created. Select it to make it active.');
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  async function profile(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setNotice('');
    try {
      const d = await api('/auth/profile', {
        method: 'PATCH',
        body: {
          name
        }
      });
      account.setUser(d.user);
      setNotice('Your name was updated.');
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  return <>{mediaBusiness&&<React.Suspense fallback={<p role="status">{tr('Loading private photos…')}</p>}><PrivateMediaPanel business={mediaBusiness} onClose={()=>setMediaBusiness(null)}/></React.Suspense>}{creditBusiness&&<React.Suspense fallback={<p role="status">{tr('Loading credit wallet…')}</p>}><CreditWalletPanel business={creditBusiness} onClose={()=>setCreditBusiness(null)}/></React.Suspense>}{plansBusiness&&<React.Suspense fallback={<p role="status">{tr('Loading plan…')}</p>}><PlansPanel business={plansBusiness} onClose={()=>setPlansBusiness(null)}/></React.Suspense>}{inventoryBusiness&&<React.Suspense fallback={<p role="status">{tr('Loading stock…')}</p>}><InventoryPanel business={inventoryBusiness} onClose={()=>setInventoryBusiness(null)}/></React.Suspense>}{catalogueBusiness&&<React.Suspense fallback={<p role="status">{tr('Loading catalogue…')}</p>}><CataloguePanel business={catalogueBusiness} onClose={()=>setCatalogueBusiness(null)}/></React.Suspense>} {staffBusiness && <StaffInvitationsPanel business={staffBusiness} onClose={() => setStaffBusiness(null)} />} {branchBusiness && <BranchesPanel business={branchBusiness} onClose={() => setBranchBusiness(null)} />} {brandingBusiness && <BusinessBrandingPanel business={brandingBusiness} onClose={() => setBrandingBusiness(null)} onChanged={load} />} {accessBusiness && <WorkspaceAccessPanel business={accessBusiness} onClose={() => setAccessBusiness(null)} onChanged={load} />}<ErrorBox error={error} />{notice && <div className="notice" role="status">{tr(notice)}</div>}<section className="panel"><div className="panel-heading"><div><h3>{"" + tr("Your business workspaces") + ""}</h3><p className="muted">{"" + tr("Each workspace has its own membership and settings.") + ""}</p></div><button className="primary" disabled={busy} onClick={() => {
          setCreating(true);
          setEditing(null);
          setForm(defaults);
        }}>{"" + tr("+ New workspace") + ""}</button></div>{loading ? <p role="status">{"" + tr("Loading workspaces\u2026") + ""}</p> : items.length ? <div className="business-grid">{items.map(b => <article className={'business-card brand-business-card ' + (selected === b.id ? 'selected' : '')} style={{
          '--card-brand': b.brand_primary || '#214B3A'
        }} key={b.id}><div className="business-card-top"><BrandMark business={b} /><span className={'badge ' + (selected === b.id ? '' : 'neutral')}>{selected === b.id ? tr("Active workspace") : tr(b.role)}</span></div><h3>{b.name}</h3><p>{b.timezone} · {b.currency}</p><p className="setup-card-label">{b.setup_confirmed ? tr("Business setup complete \u2713") : tr("Business setup pending")}</p><div className="business-actions">{b.permissions?.includes('media.capture')&&<button className="secondary" disabled={busy} onClick={()=>setMediaBusiness(b)}>{tr('Private photos & consent')}</button>}{b.permissions?.includes('settings.update')&&<button className="secondary" disabled={busy} onClick={()=>setCreditBusiness(b)}>{tr('Credit wallet')}</button>}{b.permissions?.includes('settings.update')&&<button className="secondary" disabled={busy} onClick={()=>setPlansBusiness(b)}>{tr('Plans & usage')}</button>}{b.permissions?.includes('inventory.view')&&<button className="secondary" disabled={busy} onClick={()=>setInventoryBusiness(b)}>{tr('Branch inventory')}</button>}{b.permissions?.includes('catalogue.view')&&<button className="primary" disabled={busy} onClick={()=>setCatalogueBusiness(b)}>{tr('Product catalogue')}</button>}<button className={selected === b.id ? 'secondary' : 'primary'} disabled={busy || selected === b.id} onClick={() => choose(b.id)}>{selected === b.id ? tr("Selected") : tr("Open workspace \u2192")}</button>{b.permissions?.includes('settings.update') && <button className="text-button" disabled={busy} onClick={() => {
              setEditing(b.id);
              setCreating(true);
              setForm({
                name: b.name,
                timezone: b.timezone,
                currency: b.currency
              });
            }}>{"" + tr("Edit settings") + ""}</button>}<button className="secondary" disabled={busy} onClick={() => setBrandingBusiness(b)}>{b.permissions?.includes('settings.update') ? tr("Shop setup & branding") : tr("View shop details")}</button><button className="secondary" disabled={busy} onClick={() => setBranchBusiness(b)}>{"" + tr("Branches") + ""}</button>{b.permissions?.includes('members.manage') && <button className="primary" disabled={busy} onClick={() => setStaffBusiness(b)}>{"" + tr("Invite staff") + ""}</button>}<button className="secondary" disabled={busy} onClick={() => setAccessBusiness(b)}>{"" + tr("Roles & access") + ""}</button></div></article>)}</div> : <p>{"" + tr("No active memberships. Create a workspace or ask your business owner for access.") + ""}</p>}{error && <button className="secondary" onClick={load}>{"" + tr("Reload workspaces") + ""}</button>}</section>
 {creating && <section className="panel workspace-editor"><div className="panel-heading"><h3>{editing ? tr("Edit workspace") : tr("Create a workspace")}</h3><button className="text-button" disabled={busy} onClick={() => {
          setCreating(false);
          setEditing(null);
        }}>{"" + tr("Cancel") + ""}</button></div><form onSubmit={save}><div className="form-grid"><label>{"" + tr("Business name") + ""}<input required autoFocus maxLength={120} value={form.name} onChange={e => setForm({
              ...form,
              name: e.target.value
            })} /></label><label>{"" + tr("Timezone") + ""}<input required placeholder={tr("Asia/Colombo")} value={form.timezone} onChange={e => setForm({
              ...form,
              timezone: e.target.value
            })} /></label><label>{"" + tr("Currency") + ""}<select value={form.currency} onChange={e => setForm({
              ...form,
              currency: e.target.value
            })}>{['LKR', 'USD', 'EUR', 'GBP', 'INR', 'AUD', 'AED'].map(c => <option key={c} value={c}>{c}</option>)}</select></label></div><p className="footnote">{"" + tr("Currency is a workspace setting. It does not convert prices or configure subscription billing.") + ""}</p><button className="primary" disabled={busy}>{busy ? tr("Saving\u2026") : tr("Save workspace")}</button></form></section>}
 <section className="panel"><h3>{"" + tr("Account profile") + ""}</h3><form className="profile-form" onSubmit={profile}><label>{"" + tr("Your name") + ""}<input required maxLength={100} value={name} onChange={e => setName(e.target.value)} /></label><label>{"" + tr("Verified email") + ""}<input readOnly value={account.user.email} /></label><button className="secondary" disabled={busy}>{"" + tr("Save name") + ""}</button></form></section></>;
}

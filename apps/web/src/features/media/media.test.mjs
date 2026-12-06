import test from 'node:test';
import assert from 'node:assert/strict';
import {consentBody,photoError,mediaActive,mediaStates} from './media.mjs';
test('consent requires each separate confirmation and sends only server policy identity',()=>{
 const policy={version:'v1',locale:'ta',text:'Notice'},checks={adult:true,customer:true,recorder:true};
 for(const key of Object.keys(checks))assert.equal(consentBody(policy,{...checks,[key]:false},'key'),null);
 assert.deepEqual(consentBody(policy,checks,'key'),{request_id:'key',policy_version:'v1',consent_locale:'ta',customer_agreed:true,adult_confirmed:true,recorder_confirmed:true});
 assert.equal(consentBody(null,checks,'key'),null);
});
test('photo selection rejects unsupported, empty and oversized files',()=>{
 assert.ok(photoError(null));assert.ok(photoError({name:'x.svg',type:'image/svg+xml',size:500}));assert.ok(photoError({name:'x.jpg',type:'image/jpeg',size:0}));assert.ok(photoError({name:'x.png',type:'image/png',size:5242881}));assert.equal(photoError({name:'face.JPG',type:'image/jpeg',size:1000}),null);
});
test('client preview expires at the exact deadline and never revives removed consent',()=>{
 const now=Date.parse('2026-11-03T10:00:00Z'),row={status:'active',expires_at:'2026-11-03T10:00:00Z'};
 assert.equal(mediaActive(row,now-1),true);assert.equal(mediaActive(row,now),false);
 assert.equal(mediaActive({...row,withdrawn_at:'2026-11-03T09:00:00Z'},now-1),false);assert.equal(mediaActive({...row,status:'deleted'},now-1),false);assert.equal(mediaActive({...row,expires_at:'bad'},now),false);
});
test('privacy states remain distinct for the user',()=>assert.equal(new Set(Object.values(mediaStates)).size,4));

export const mediaStates={active:'Active',withdrawn:'Consent withdrawn',deleted:'Photo deleted',expired:'Photo expired'};
export function consentBody(policy,checks,key){
 if(!policy||!checks.customer||!checks.adult||!checks.recorder)return null;
 return {request_id:key,policy_version:policy.version,consent_locale:policy.locale,customer_agreed:true,adult_confirmed:true,recorder_confirmed:true};
}
export function photoError(file){
 if(!file)return 'Choose a photo.';
 if(!['image/jpeg','image/png','image/webp'].includes(file.type)||!/[.](jpe?g|png|webp)$/i.test(file.name))return 'Choose a JPG, PNG or WebP photo.';
 if(!file.size||file.size>5*1024*1024)return 'Photo must be between 1 byte and 5 MB.';
 return null;
}
export function mediaActive(row,now=Date.now()){
 return !!row&&row.status==='active'&&!row.withdrawn_at&&!row.deletion_requested_at&&Number.isFinite(Date.parse(row.expires_at))&&Date.parse(row.expires_at)>now;
}

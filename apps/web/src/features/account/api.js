import {currentLocale} from '../../i18n/react';
export class ApiError extends Error {
 constructor(message,status,errors={}){super(message);this.status=status;this.errors=errors;}
}
export async function api(path, options={}) {
 const {timeoutMs=20000,...requestOptions}=options;
 const method=options.method||'GET';
 const headers={Accept:'application/json','Accept-Language':currentLocale(),...options.headers};
 if(method!=='GET'){
  const csrf=await fetch('/api/v1/auth/csrf',{credentials:'same-origin',headers:{Accept:'application/json','Accept-Language':currentLocale()},cache:'no-store',signal:AbortSignal.timeout(15000)});
  if(!csrf.ok)throw new ApiError('Cannot establish a secure session. Check the API connection.',csrf.status);
  headers['X-CSRF-TOKEN']=(await csrf.json()).token;
  if(!(options.body instanceof FormData))headers['Content-Type']='application/json';
 }
 let response;
 try { response=await fetch('/api/v1'+path,{...requestOptions,method,headers,credentials:'same-origin',cache:'no-store',signal:AbortSignal.timeout(timeoutMs),body:options.body===undefined?undefined:options.body instanceof FormData?options.body:JSON.stringify(options.body)}); }
 catch {throw new ApiError('Could not reach the API. Check your connection and try again.',0);}
 if(response.status===204)return null;
 const data=await response.json().catch(()=>({}));
 if(!response.ok)throw new ApiError(response.status===419?'Your session expired. Refresh this page and try again.':data.message||'The request could not be completed.',response.status,data.errors||{});
 return data;
}

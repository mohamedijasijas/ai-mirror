import catalog from './catalog.json' with {type:'json'};
const canonical=new Map(Object.entries(catalog).flatMap(([key,row])=>[row.ta,row.si].filter(v=>v!==key).map(v=>[v,key])));
export const LOCALES=['en','ta','si'];
export const STORAGE_KEY='mirror.dashboard.locale.v1';
export function normalizeLocale(value){const code=String(value||'').toLowerCase().split(/[-_]/)[0];return LOCALES.includes(code)?code:'en';}
export function readLocale(storage){try{return normalizeLocale(storage.getItem(STORAGE_KEY));}catch{return 'en';}}
export function saveLocale(storage,locale){try{storage.setItem(STORAGE_KEY,normalizeLocale(locale));return true;}catch{return false;}}
export function translate(locale,key,values=[]){
 if(typeof key!=='string')return key;
 const source=catalog[key]?key:canonical.get(key)||key;
 const text=catalog[source]?.[normalizeLocale(locale)]||key;
 return text.replace(/\{(\d+)\}/g,(match,index)=>index in values?String(values[index]):match);
}
export {catalog};

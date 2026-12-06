import React,{useSyncExternalStore,useState,useId} from 'react';
import {normalizeLocale,readLocale,saveLocale,translate,LOCALES} from './core.mjs';
import './languages.css';
let locale='en';try{locale=readLocale(globalThis.localStorage);}catch{}
const listeners=new Set();
export function currentLocale(){return locale;}
function subscribe(callback){listeners.add(callback);return()=>listeners.delete(callback);}
function emit(){document.documentElement.lang=locale;document.documentElement.dir='ltr';for(const callback of listeners)callback();}
export function useLocale(){return useSyncExternalStore(subscribe,currentLocale,()=> 'en');}
export function setLocale(value){locale=normalizeLocale(value);let saved=false;try{saved=saveLocale(localStorage,locale);}catch{}emit();return saved;}
export function tr(key,values=[]){if(key&&typeof key==='object'&&'messageKey' in key)return translate(locale,key.messageKey,key.values);return translate(locale,key,values);}
export function localeTag(){return {en:'en-LK',ta:'ta-LK',si:'si-LK'}[locale];}
if(typeof window!=='undefined'){
 document.documentElement.lang=locale;
 window.addEventListener('storage',event=>{if(event.key==='mirror.dashboard.locale.v1'||event.key===null){locale=normalizeLocale(event.newValue);emit();}});
}
export function LanguageSwitcher(){
 const active=useLocale();const id=useId();const [notice,setNotice]=useState('');
 return <div className="locale-control"><label htmlFor={id}>{tr('Language')}</label><select id={id} aria-label={tr('Dashboard language')} value={active} onChange={event=>{const saved=setLocale(event.target.value);setNotice(saved?'Language preference saved in this browser.':'Language changed for this tab. Browser storage is unavailable.');}}>{LOCALES.map(code=><option key={code} value={code} lang={code}>{{en:'English',ta:'தமிழ்',si:'සිංහල'}[code]}</option>)}</select><span className="locale-announcement" role="status">{tr(notice)}</span></div>;
}

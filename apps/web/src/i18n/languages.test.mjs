import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {LOCALES,STORAGE_KEY,normalizeLocale,readLocale,saveLocale,translate,catalog} from './core.mjs';
const here=path.dirname(fileURLToPath(import.meta.url));
test('supported locales normalize safely and unsupported values fall back',()=>{
 assert.deepEqual(LOCALES,['en','ta','si']);assert.equal(normalizeLocale('TA-lk'),'ta');assert.equal(normalizeLocale('si_LK'),'si');for(const value of ['fr','../../private','<script>',null])assert.equal(normalizeLocale(value),'en');
});
test('language survives storage reload without changing other browser values',()=>{
 const values=new Map([['business','private-selection']]);const storage={getItem:k=>values.get(k),setItem:(k,v)=>values.set(k,v)};
 assert.equal(saveLocale(storage,'ta'),true);assert.equal(readLocale(storage),'ta');assert.equal(values.get('business'),'private-selection');assert.equal(values.get(STORAGE_KEY),'ta');
});
test('blocked storage stays usable with a safe default',()=>{
 const storage={getItem(){throw Error('Blocked')},setItem(){throw Error('Blocked')}};assert.equal(readLocale(storage),'en');assert.equal(saveLocale(storage,'si'),false);
});
test('catalog has complete nonempty translations and identical interpolation slots',()=>{
 for(const [key,row] of Object.entries(catalog)){assert.equal(row.en,key);const slots=s=>(s.match(/\{\d+\}/g)||[]).sort();for(const locale of LOCALES){assert.equal(typeof row[locale],'string',key);assert.ok(row[locale].trim(),key);assert.deepEqual(slots(row[locale]),slots(key),key);}}
});
test('parameters stay literal and are never translated as user content',()=>{
 const value='Overview <script>alert(1)</script> {1}';assert.equal(translate('ta','Join {0}',[value]),value+' உடன் இணையவும்');assert.equal(translate('si','Join {0}',[value]),value+' වෙත එක් වන්න');
});
test('unknown keys and machine values are preserved',()=>{
 for(const locale of LOCALES){assert.equal(translate(locale,'DarlzzMart'), 'DarlzzMart');assert.equal(translate(locale,'KDY-01'),'KDY-01');assert.equal(translate(locale,32),32);}
});
test('core staff and owner routes have visible translations',()=>{
 for(const key of ['My workspace','Sign in →','Create staff account & join →','Roles & access','Branches','Your assigned branches','Invite staff','Save workspace','Password','Dashboard language'])for(const locale of ['ta','si'])assert.notEqual(translate(locale,key),key,key);
});
test('roadmap names and phases all have complete catalogs',()=>{
 const roadmap=JSON.parse(fs.readFileSync(path.join(here,'../roadmap.json'),'utf8'));for(const row of roadmap)for(const key of [row.name,row.phase,row.status])assert.ok(catalog[key],key);
});

test('previously localized common API messages can switch back to English',()=>{const key='Your workspace role does not allow this action.';assert.equal(translate('en',translate('ta',key)),key);assert.equal(translate('si',translate('ta',key)),translate('si',key));});

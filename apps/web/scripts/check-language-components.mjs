import {buildSync} from 'esbuild';
import {createRequire} from 'node:module';
import {tmpdir} from 'node:os';
import path from 'node:path';
import fs from 'node:fs';
import {fileURLToPath} from 'node:url';
const web=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const temp=fs.mkdtempSync(path.join(tmpdir(),'mirror-languages-'));
try{
 const bundle=path.join(temp,'components.cjs');
 buildSync({entryPoints:[path.join(web,'src/i18n/component-check.jsx')],bundle:true,platform:'node',format:'cjs',outfile:bundle,loader:{'.css':'empty','.ttf':'empty'},logLevel:'warning'});
 globalThis.window={location:{search:'',hash:''},addEventListener(){}};
 globalThis.document={documentElement:{}};
 createRequire(import.meta.url)(bundle);
}finally{fs.rmSync(temp,{recursive:true,force:true});}

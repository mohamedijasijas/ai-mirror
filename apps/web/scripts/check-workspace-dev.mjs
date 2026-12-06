import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import path from 'node:path';
const web=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const port=5198;
const child=spawn(process.execPath,[path.join(web,'node_modules/vite/bin/vite.js'),'--host','127.0.0.1','--port',String(port),'--strictPort'],{cwd:web,stdio:['ignore','pipe','pipe']});
let output='',exitCode=null;
child.stdout.on('data',b=>output+=b);child.stderr.on('data',b=>output+=b);child.on('exit',code=>exitCode=code);child.on('error',e=>output+=e.message);
try{
 let code;
 for(let attempt=0;attempt<100;attempt++){
  assert.equal(exitCode,null,'Vite exited before the check: '+output);
  try{const response=await fetch(`http://127.0.0.1:${port}/src/features/account/BusinessWorkspace.jsx`,{signal:AbortSignal.timeout(1500)});if(response.ok){code=await response.text();break;}}catch{}
  await new Promise(resolve=>setTimeout(resolve,100));
 }
 assert.ok(code,'Vite did not serve the workspace module: '+output);
 const declaration=code.indexOf('const CataloguePanel = React.lazy(');
 const binding=code.indexOf('const React =');
 for(const m of code.matchAll(/const (\w+Panel) = React\.lazy\(/g))assert.ok(binding>=0&&binding<m.index,'React must initialize before '+m[1]);
 assert.ok(declaration>=0,'Expected lazy catalogue declaration in the dev transform');
 assert.ok(binding>=0&&binding<declaration,'React must initialize before the lazy catalogue in the Vite dev transform');
 const reactImport=[...code.matchAll(/import (\w+) from [^;]+; const React = ([^;]+);/g)].find(m=>m.index===code.lastIndexOf('import ',binding));
 assert.ok(reactImport,'Expected Vite React interoperability binding');
 const lazyLine=code.slice(declaration,code.indexOf('\n',declaration));
 const refreshNames=[...new Set(lazyLine.match(/\b_c\d*\b/g)||[])];
 const run=new Function(reactImport[1],`${refreshNames.length?'let '+refreshNames.join(',')+';':''} ${code.slice(binding,code.indexOf(';',binding)+1)} ${lazyLine} return CataloguePanel;`);
 assert.equal(run({lazy:()=> 'lazy-component'}),'lazy-component');
 console.log('Workspace Vite dev check passed: React initializes before lazy catalogue.');
}finally{
 const stopped=new Promise(resolve=>child.once('exit',resolve));
 if(child.exitCode===null){child.kill();await Promise.race([stopped,new Promise(resolve=>setTimeout(resolve,3000))]);if(child.exitCode===null)child.kill('SIGKILL');}
}

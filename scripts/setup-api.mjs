import {existsSync,cpSync,readFileSync,writeFileSync} from 'node:fs';
import {spawnSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import path from 'node:path';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const target=path.join(root,'apps','api');
function run(command,args,cwd=root){
 let executable=command;
 let argumentsList=args;
 // Avoid cmd.exe interpolation for project paths containing spaces or shell characters.
 if(command==='composer' && process.platform==='win32'){
  const found=spawnSync('where.exe',['composer'],{encoding:'utf8'});
  const candidates=(found.stdout||'').trim().split(/\r?\n/).filter(Boolean);
  const phar=candidates.map(file=>path.join(path.dirname(file),'composer.phar')).find(file=>existsSync(file));
  if(!phar)throw new Error('Cannot locate composer.phar beside Composer. Install Composer using the official Windows installer, or create apps/api manually following the setup guide.');
  executable='php';argumentsList=[phar,...args];
 }
 const result=spawnSync(executable,argumentsList,{cwd,stdio:'inherit',shell:false});
 if(result.error||result.status!==0)throw new Error(`${command} failed. Check the output above.`,{cause:result.error});
}
try{
 if(existsSync(target))throw new Error('apps/api already exists. Setup will not overwrite it. If a prior install failed, inspect that folder before renaming it and retrying.');
 run('php',['--version']);run('composer',['--version']);
 // No automatic database migration: the developer chooses a dedicated database first.
 run('composer',['create-project','laravel/laravel',target,'^12.0','--prefer-dist','--no-interaction']);
 cpSync(path.join(root,'apps','api-overlay'),target,{recursive:true});
 const bootstrap=path.join(target,'bootstrap','app.php');
 let source=readFileSync(bootstrap,'utf8');
 if(!source.includes("api: __DIR__.'/../routes/api.php'")){
 const marker="web: __DIR__.'/../routes/web.php',";
 if(!source.includes(marker))throw new Error('Laravel bootstrap structure changed. Add routes/api.php to withRouting manually before continuing.');
 source=source.replace(marker,marker+"\n        api: __DIR__.'/../routes/api.php',");writeFileSync(bootstrap,source);
 }
 run('php',['artisan','route:list','--path=api/v1'],target);
 console.log('\nAPI source ready. Follow SETUP-WINDOWS.md to configure MySQL, then run migrations and tests.');
}catch(error){console.error(error.message);process.exitCode=1;}

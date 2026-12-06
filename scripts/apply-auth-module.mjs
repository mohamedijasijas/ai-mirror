import {readFileSync,writeFileSync,existsSync,cpSync} from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const api=path.join(root,'apps/api');
try {
 if(!existsSync(path.join(api,'artisan')))throw new Error('Run this from the existing ai-mirror project after extracting the patch. apps/api/artisan must exist.');
 const webFile=path.join(api,'routes/web.php');
 const providersFile=path.join(api,'bootstrap/providers.php');
 const routes=readFileSync(webFile,'utf8');const providers=readFileSync(providersFile,'utf8');
 if(!providers.includes('];'))throw new Error('Unexpected providers.php format. No integration files were changed.');
 if(!routes.includes("require __DIR__.'/mirror.php';"))writeFileSync(webFile,routes.trimEnd()+"\n\nrequire __DIR__.'/mirror.php';\n");
 if(!providers.includes('App\\Providers\\MirrorServiceProvider::class'))writeFileSync(providersFile,providers.replace('];','    App\\Providers\\MirrorServiceProvider::class,\n];'));
 console.log('Module routes and provider registered. Now run the migration and tests in MODULE-05-06-INSTALL.md.');
} catch(error){console.error(error.message);process.exitCode=1;}

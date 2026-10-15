const {execFileSync}=require('node:child_process');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const files=execFileSync('rg',['--files','-g','*.js','-g','*.cjs','-g','!globals.properties','public/assets/js','tests'],{cwd:root,encoding:'utf8'}).trim().split(/\r?\n/);
files.push('app/code-frame-runtime.js','public/assets/vendor/jquery/jquery-4.0.0.min.js');
for(const file of files)execFileSync(process.execPath,['--check',file],{cwd:root,stdio:'pipe'});
console.log(files.length+' JavaScript files passed syntax checks');

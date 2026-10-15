from pathlib import Path
import subprocess
import json
root=Path(__file__).resolve().parents[1]
files=subprocess.check_output(['rg','--files','-g','*.php','-g','!globals.properties','app','public'],cwd=root,text=True).splitlines()
paths=['/var/www/'+('html/'+p[7:] if p.startswith('public\\') or p.startswith('public/') else p.replace('\\','/')) for p in files]
paths=[p.replace('\\','/') for p in paths]
code='$paths=json_decode(stream_get_contents(STDIN),true);foreach($paths as $path){exec("php -l ".escapeshellarg($path)." 2>&1",$output,$status);if($status){echo implode("\n",$output);exit($status);}$output=[];}echo count($paths)." PHP files passed syntax checks\n";'
result=subprocess.run(['docker','compose','-f','compose.preview.yml','exec','-T','preview','php','-r',code],cwd=root,input=json.dumps(paths),text=True)
raise SystemExit(result.returncode)

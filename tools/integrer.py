"""Intégration non destructive : py chemin/vers/integrer.py chemin/vers/TSS"""
from pathlib import Path
import sys, json, shutil, datetime
source=Path(__file__).resolve().parents[1]
root=Path(sys.argv[1] if len(sys.argv)>1 else '.').resolve()
if not (root/'app/commun.php').is_file() or not (root/'vercel.json').is_file():
    raise SystemExit('Indiquez le dossier racine de TSS.')
changes={}
def read(name): return (root/name).read_text(encoding='utf-8-sig')
def put(name,value): changes[name]=value
def replace_once(s,old,new):
    if s.count(old)!=1: raise SystemExit('Ancre introuvable ou ambiguë : '+old[:100])
    return s.replace(old,new,1)
s=read('app/commun.php')
if "'/tss-mobile.php'" not in s:
    s=replace_once(s,"require_once __DIR__ . '/base.php';","require_once __DIR__ . '/base.php';\nrequire_once __DIR__ . '/tss-mobile.php';")
if '/tss-mobile.css' not in s:
    s=replace_once(s,'</head>','    <link rel="stylesheet" href="/tss-mobile.css">\n</head>')
if 'viewport-fit=cover' not in s:s=s.replace('width=device-width, initial-scale=1','width=device-width, initial-scale=1, viewport-fit=cover',1)
if '/manifest.json' not in s:s=replace_once(s,'</head>','    <link rel="manifest" href="/manifest.json">\n    <meta name="theme-color" content="#174a32">\n    <link rel="apple-touch-icon" href="/icons/icon-192.png">\n</head>')
if 'tssMobileNav(' not in s and 'class="mobile-navigation"' not in s:s=replace_once(s,'</header>','</header>\n<?php tssMobileNav($page,$connecte); ?>')
if 'tssAppPanel(' not in s:s=replace_once(s,'</footer>','</footer>\n<?php tssAppPanel(); ?>')
put('app/commun.php',s)
s=read('api/index.php')
if "'notifications'" not in s:s=replace_once(s,"'espace-membre'];","'espace-membre','notifications'];")
# Le routeur local PHP sert également les nouveaux fichiers statiques.
if 'TSS_STATIC_PWA' not in s:s=replace_once(s,"$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);","$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);\n// TSS_STATIC_PWA\nif (PHP_SAPI === 'cli-server' && in_array($path, ['/manifest.json','/icons/icon-192.png','/icons/icon-512.png','/sw.js','/tss-app.js','/tss-mobile.css','/mobile.css','/tableau-liens.js'], true)) { return false; }")
put('api/index.php',s)
v=json.loads(read('vercel.json'))
for rule in v['rewrites']:
    if 'espace-membre).php' in rule['source']:rule['source']=rule['source'].replace('espace-membre).php','espace-membre|notifications).php')
if not any('notifications' in r['source'] for r in v['rewrites']):raise SystemExit('Route Vercel non reconnue.')
put('vercel.json',json.dumps(v,ensure_ascii=False,indent=2)+'\n')
c=json.loads(read('composer.json')) if (root/'composer.json').exists() else json.loads((source/'composer.json').read_text())
c.setdefault('require',{}).setdefault('minishlink/web-push','^10.0 || ^11.0');put('composer.json',json.dumps(c,indent=2)+'\n')
for name in ['app/notifications.php','app/tss-mobile.php','public/sw.js','public/tss-app.js','public/tss-mobile.css','sql/notifications.sql','tools/vapid.php']:
    content=(source/name).read_text(encoding='utf-8')
    if (root/name).exists() and read(name)!=content:raise SystemExit('Fichier déjà présent et différent : '+name+' ; fusion manuelle nécessaire.')
    put(name,content)
if not (root/'public/manifest.json').exists():put('public/manifest.json',(source/'public/manifest.json').read_text())
for name in ['public/icons/icon-192.png','public/icons/icon-512.png']:
    if not (root/name).is_file():raise SystemExit('Icône manquante : '+name+' ; terminez la V1 avant intégration.')
backup=root.parent/(root.name+'-backup-mobile-'+datetime.datetime.now().strftime('%Y%m%d-%H%M%S-%f'))
for name,content in changes.items():
    p=root/name
    if p.exists():
        target=backup/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,target)
    p.parent.mkdir(parents=True,exist_ok=True);p.write_text(content,encoding='utf-8')
print('Intégration terminée. Sauvegarde :',backup)
print('Exécutez la migration Neon, composer install et configurez VAPID avant déploiement.')

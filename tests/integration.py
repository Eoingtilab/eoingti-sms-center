#!/usr/bin/env python3
"""ROOM-PC isolated WordPress + MariaDB + Chromium QA. No live NHN or production server."""
from pathlib import Path
import os, subprocess, shutil, tempfile, socket, secrets, time, urllib.request, json, sys, hashlib, argparse
root=Path(__file__).resolve().parent.parent
envroot=root/'.test-env'
base_wp=envroot/'wordpress'
mdb=envroot/'mariadb-11.4.10-winx64'
php=shutil.which('php')
node=shutil.which('node')
assert php and node and base_wp.is_dir() and mdb.is_dir()
assert hashlib.sha256((envroot/'mariadb-11.4.10-winx64.zip').read_bytes()).hexdigest()=='fb7c76f0804321ee373daa49145f2056d2d88f321b614130adeb05a1644ea003'
ap=argparse.ArgumentParser();ap.add_argument('--mode',choices=['fresh','upgrade','layout','all'],default='all');args=ap.parse_args()
archive=root/'artifacts'/'eoingti-sms-center-1.1.0-rc.1.zip'
original=root/'incoming'/'eoingti-sms-center-1.0.0.zip'
assert archive.is_file() and original.is_file()
run=Path(tempfile.mkdtemp(prefix='qa-',dir=envroot))
print('QA_PATH',run,flush=True)
pw=lambda:secrets.token_hex(20)
def port():
    with socket.socket() as s:s.bind(('127.0.0.1',0));return s.getsockname()[1]
def execute(cmd,**kw):
    proc=subprocess.run([str(a) for a in cmd],**kw)
    if proc.returncode!=0:raise RuntimeError('Command failed: '+Path(str(cmd[0])).name+' ('+str(proc.returncode)+')')
    return proc
dbport=port();rootpw=pw();dbpw=pw()
dbdata=run/'db'
dbexe=mdb/'bin'/'mariadbd.exe'
client=mdb/'bin'/'mariadb.exe'
dbadmin=mdb/'bin'/'mariadb-admin.exe'
dbenv=os.environ.copy();dbenv['MYSQL_PWD']=rootpw
clientargs=[client,'--protocol=TCP','--host=127.0.0.1',f'--port={dbport}','--user=root','--default-character-set=utf8mb4']
def sql(text):
    return execute(clientargs+['--execute',text],env=dbenv,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
php_args=[php,'-d','extension=mysqli','-d','upload_max_filesize=8M','-d','post_max_size=12M','-d','max_execution_time=120','-d','memory_limit=256M']
def wait_for(fn, label, process, seconds=45):
    end=time.monotonic()+seconds
    while time.monotonic()<end:
        if process.poll() is not None:raise RuntimeError(label+' exited')
        try:
            if fn():return
        except (OSError,subprocess.SubprocessError,urllib.error.URLError):pass
        time.sleep(.25)
    raise RuntimeError(label+' failed readiness')
def phpstr(s):return "'"+str(s).replace('\\','\\\\').replace("'","\\'")+"'"
def configure(wp,base,db,userpw,subpw):
    vals={'DB_NAME':db,'DB_USER':'esms_qa','DB_PASSWORD':dbpw,'DB_HOST':f'127.0.0.1:{dbport}','DB_CHARSET':'utf8mb4','DB_COLLATE':'','WP_HOME':base,'WP_SITEURL':base}
    for k in ['AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT']:vals[k]=pw()
    cfg='<?php\n'+''.join('define('+phpstr(k)+','+phpstr(v)+');\n' for k,v in vals.items())
    cfg+="$table_prefix='wp_';\n"
    for k,v in {'WP_DEBUG':'true','WP_DEBUG_LOG':'true','WP_DEBUG_DISPLAY':'false','DISABLE_WP_CRON':'true','WP_AUTO_UPDATE_CORE':'false','AUTOMATIC_UPDATER_DISABLED':'true','WP_HTTP_BLOCK_EXTERNAL':'true','ESMS_QA':'true','FS_METHOD':"'direct'"}.items():cfg+=f"define('{k}',{v});\n"
    cfg+="if (!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');\nrequire_once ABSPATH.'wp-settings.php';\n"
    (wp/'wp-config.php').write_text(cfg,encoding='utf-8')
    mu=wp/'wp-content'/'mu-plugins';mu.mkdir(exist_ok=True)
    shutil.copy2(root/'tests'/'fixtures'/'mock-nhn.php',mu/'esms-qa-mock.php')
    with (mu/'esms-qa-mock.php').open('a',encoding='utf-8') as f:f.write("\nadd_filter('pre_wp_mail',fn()=>true);\n")
    install=wp/'qa-install.php'
    install.write_text("<?php\nif(PHP_SAPI!=='cli')exit;\n$_SERVER['HTTP_HOST']="+phpstr(base.split('//')[1])+";\n$_SERVER['REQUEST_URI']='/';\ndefine('WP_INSTALLING',true);\nrequire __DIR__.'/wp-load.php';\nrequire ABSPATH.'wp-admin/includes/upgrade.php';\nwp_install('EOINGTI SMS QA','qa_admin','qa@example.invalid',false,'',"+phpstr(userpw)+",'');\n$id=wp_create_user('qa_subscriber',"+phpstr(subpw)+",'sub@example.invalid');\nif(is_wp_error($id))exit(1);\n(new WP_User($id))->set_role('subscriber');\necho 'WP_INSTALLED '.get_bloginfo('version').PHP_EOL;\n",encoding='utf-8')
    execute(php_args+[install],cwd=wp)
    install.unlink()
def test(mode):
    wp=run/('wp-'+mode)
    shutil.copytree(base_wp,wp)
    db='esms_qa_'+mode
    sql(f"CREATE DATABASE {db} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON {db}.* TO 'esms_qa'@'127.0.0.1';")
    httpport=port();base=f'http://127.0.0.1:{httpport}'
    userpw=pw();subpw=pw()
    configure(wp,base,db,userpw,subpw)
    evidence=run/('evidence-'+mode);evidence.mkdir()
    env=os.environ.copy()
    env.update({'ESMS_QA_PLAYWRIGHT':str(Path.home()/'RemoteDev'/'playwright-core-e2e-cache'/'node_modules'/'playwright-core'),'ESMS_QA_CHROME':str(Path.home()/'AppData'/'Local'/'ms-playwright'/'chromium-1243'/'chrome-win64'/'chrome.exe'),'ESMS_QA_BASE':base,'ESMS_QA_ZIP':str(archive),'ESMS_QA_ORIGINAL':str(original),'ESMS_QA_MODE':mode,'ESMS_QA_USER':'qa_admin','ESMS_QA_PASSWORD':userpw,'ESMS_QA_SUBSCRIBER':'qa_subscriber','ESMS_QA_SUB_PASSWORD':subpw,'ESMS_QA_EVIDENCE':str(evidence)})
    assert Path(env['ESMS_QA_CHROME']).exists() and Path(env['ESMS_QA_PLAYWRIGHT']).exists()
    with (run/(mode+'-http.log')).open('wb') as log:
        server=subprocess.Popen(php_args+['-S',f'127.0.0.1:{httpport}','-t',str(wp)],cwd=wp,stdout=log,stderr=subprocess.STDOUT)
        try:
            wait_for(lambda:urllib.request.urlopen(base+'/wp-login.php',timeout=3).status==200,'PHP server',server)
            execute([node,root/'tests'/'browser.cjs'],env=env,cwd=root,timeout=240)
            debug=wp/'wp-content'/'debug.log'
            if debug.exists():
                text=debug.read_text(errors='replace')
                relevant=[line for line in text.splitlines() if ('Fatal error' in line or 'Warning' in line or 'Deprecated' in line) and '/wp-content/plugins/eoingti-sms-center/' in line.replace(chr(92),'/')]
                if relevant:raise RuntimeError('Plugin PHP warnings: '+str(relevant[:6]))
            print('QA_SCENARIO_PASS',mode,flush=True)
        finally:
            server.terminate()
            try:server.wait(timeout=10)
            except subprocess.TimeoutExpired:server.kill();server.wait()
dbprocess=None
with (run/'mariadb.log').open('wb') as dblog:
    try:
        execute([mdb/'bin'/'mariadb-install-db.exe',f'--datadir={dbdata}',f'--password={rootpw}',f'--port={dbport}','--silent'],cwd=mdb,stdout=dblog,stderr=subprocess.STDOUT)
        dbprocess=subprocess.Popen([str(dbexe),'--no-defaults',f'--datadir={dbdata}',f'--port={dbport}','--bind-address=127.0.0.1','--innodb-buffer-pool-size=64M','--max-connections=25','--console'],cwd=mdb,stdout=dblog,stderr=subprocess.STDOUT)
        def db_ready():
            result=subprocess.run(clientargs+['--execute','SELECT 1'],env=dbenv,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
            return result.returncode==0
        wait_for(db_ready,'MariaDB',dbprocess)
        sql("CREATE USER 'esms_qa'@'127.0.0.1' IDENTIFIED BY '"+dbpw+"';")
        print('MARIADB_READY_LOOPBACK',dbport,flush=True)
        for mode in (['fresh','upgrade'] if args.mode=='all' else [args.mode]):test(mode)
        print('INTEGRATION_PASS',args.mode,flush=True)
    finally:
        if dbprocess and dbprocess.poll() is None:
            subprocess.run([str(dbadmin),'--protocol=TCP','--host=127.0.0.1',f'--port={dbport}','--user=root','shutdown'],env=dbenv,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=15)
            try:dbprocess.wait(timeout=15)
            except subprocess.TimeoutExpired:dbprocess.terminate();dbprocess.wait(timeout=10)

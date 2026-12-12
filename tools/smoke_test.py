import re, json, time, subprocess, requests
B='http://localhost:8080'
ok=bad=0
def chk(name,cond,extra=''):
    global ok,bad
    if cond: ok+=1
    else: bad+=1; print('FAIL',name,extra)
def tok(html):
    m=re.search(r'name="csrf_test_name" value="([^"]+)"',html) or re.search(r'name="csrf-token" content="([^"]+)"',html) or re.search(r'content="([^"]+)"[^>]*name="csrf-token"',html)
    return m.group(1) if m else None
def login(email,pw):
    s=requests.Session(); r=s.get(B+'/login'); t=tok(r.text)
    r=s.post(B+'/login',data={'csrf_test_name':t,'email':email,'password':pw},allow_redirects=True)
    return s,r
# public
v=requests.Session()
for p in ['/','/leaderboard','/terms','/privacy','/login','/register','/health']:
    r=v.get(B+p); chk('public '+p,r.status_code==200,r.status_code)
r=v.get(B+'/dashboard',allow_redirects=False); chk('dashboard needs login',r.status_code in(302,303),r.status_code)
r=v.get(B+'/admin',allow_redirects=False); chk('admin needs login',r.status_code in(302,303),r.status_code)
r=v.post(B+'/login',data={'email':'regular@whiskerdash.test','password':'Demo#12345'}); chk('csrf blocks login without token',r.status_code in(403,302) and 'dashboard' not in r.url,r.status_code)
# players
for who in ['free','regular','premium','trial','grace']:
    s,r=login(f'{who}@whiskerdash.test','Demo#12345'); chk(f'login {who}','/dashboard' in r.url and r.status_code==200,(r.url,r.status_code))
    for p in ['/dashboard','/play','/shop','/profile','/api/chat']:
        r=s.get(B+p); chk(f'{who} {p}',r.status_code==200,(r.status_code,r.text[:300] if r.status_code!=200 else ''))
    r=s.get(B+'/rankings',allow_redirects=False); chk(f'{who} rankings gate',r.status_code==(302 if who=='free' else 200),r.status_code)
    r=s.get(B+'/admin',allow_redirects=False); chk(f'{who} blocked from admin',r.status_code==403,r.status_code)
# bad login
s=requests.Session(); t=tok(s.get(B+'/login').text); r=s.post(B+'/login',data={'csrf_test_name':t,'email':'regular@whiskerdash.test','password':'wrong'}); chk('bad pw stays on login','Log in' in r.text or 'login' in r.url)
# game run end to end
s,_=login('regular@whiskerdash.test','Demo#12345'); page=s.get(B+'/play').text
cfg=json.loads(__import__('html').unescape(re.search(r'id="stage" data-config="([^"]+)"',page).group(1))); H={cfg['csrfHeader']:cfg['csrf'],'X-Requested-With':'XMLHttpRequest'}
t0=time.time(); r=s.post(B+'/api/runs/start',json={'version':2},headers=H); chk('start run',r.status_code==200,r.text); run=r.json()
bot=json.loads(subprocess.check_output(['node',__import__('os').path.join(__import__('os').path.dirname(__file__),'bot.js'),str(run['seed']),'700',json.dumps(run.get('powerups') or {})]))
wait=max(0,bot['ticks']/120-3+1.5-(time.time()-t0)); time.sleep(wait)
r=s.post(B+f"/api/runs/{run['id']}/finish",json={'token':run['token'],'score':bot['score'],'ticks':bot['ticks'],'inputs':bot['inputs']},headers=H)
res=r.json(); chk('finish valid',r.status_code==200 and res.get('valid') is True,res); print('run result',res)
r=s.post(B+f"/api/runs/{run['id']}/finish",json={'token':run['token'],'score':1,'ticks':1,'inputs':[]},headers=H); chk('double finish rejected',r.status_code==422)
# cheat
r=s.post(B+'/api/runs/start',json={'version':2},headers=H); run2=r.json(); bot2=json.loads(subprocess.check_output(['node',__import__('os').path.join(__import__('os').path.dirname(__file__),'bot.js'),str(run2['seed']),'700',json.dumps(run2.get('powerups') or {})]))
r=s.post(B+f"/api/runs/{run2['id']}/finish",json={'token':run2['token'],'score':bot2['score']+50,'ticks':bot2['ticks'],'inputs':bot2['inputs']},headers=H); chk('cheat flagged',r.json().get('valid') is False,r.text)
# csrf on api
r=s.post(B+'/api/runs/start',json={}); chk('api csrf enforced',r.status_code in(403,),r.status_code)
# isolation: another tenant's run id
sf,_=login('free@whiskerdash.test','Demo#12345')
r=sf.get(B+f"/api/runs/{run['id']}"); chk('other tenant run 404',r.status_code==404,(r.status_code,r.text[:100]))
r=s.get(B+f"/api/runs/{run['id']}"); chk('own run 200',r.status_code==200)
for i in (1,2,3,4,5,6):
    a=s.get(B+f'/api/invoices/{i}').status_code; b=sf.get(B+f'/api/invoices/{i}').status_code
    chk(f'invoice {i} visible to at most one tenant',not(a==200 and b==200),(a,b))
# chat
r=s.post(B+'/api/chat',json={'body':'hello <b>world</b> http://evil.example'},headers=H); chk('chat send',r.status_code==200,r.text); print(r.json())
r=sf.post(B+'/api/chat',json={'body':'hi'},headers={cfg['csrfHeader']:cfg['csrf']}); chk('free cannot post',r.status_code in(422,403),(r.status_code,r.text))
# shop
page=s.get(B+'/shop').text; chk('shop lists skins','skin-thumb' in page)
# admin
a,r=login('admin@whiskerdash.test','Admin#12345'); chk('admin login','/admin' in r.url,r.url)
for p in ['/admin','/admin/players','/admin/players/2','/admin/runs','/admin/runs?status=flagged','/admin/chat','/admin/cards','/admin/skins','/admin/system','/admin/skins?edit=2']:
    r=a.get(B+p); chk('admin '+p,r.status_code==200,(r.status_code,r.text[:200]))
page=a.get(B+'/admin/cards').text; t=tok(page)
r=a.post(B+'/admin/cards/generate',data={'csrf_test_name':t,'type':'regular_30','quantity':'3','expires_days':'0'}); chk('generate cards',r.status_code==200 and 'Batch #' in r.text,r.status_code)
codes=re.findall(r'<div>([A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4})</div>',r.text); chk('3 codes',len(codes)==3,codes)
# redeem as free player
page=sf.get(B+'/profile').text; t=tok(page)
r=sf.post(B+'/profile/redeem',data={'csrf_test_name':t,'code':codes[0]},allow_redirects=True); chk('redeem ok','redeemed' in r.text.lower(),re.findall(r'class="flash[^>]*>([^<]+)',r.text))
r=sf.post(B+'/profile/redeem',data={'csrf_test_name':t,'code':codes[0]},allow_redirects=True); chk('reuse rejected','redeemed' not in r.text.lower() or 'already' in r.text.lower() or 'not valid' in r.text.lower() or 'invalid' in r.text.lower(),re.findall(r'class="flash[^>]*>([^<]+)',r.text))
print('ok',ok,'bad',bad)
# --- v2 additions
r=s.post(B+'/api/runs/start',json={'version':1},headers=H); chk('old client told to refresh',r.status_code==409 and r.json().get('code')=='outdated',r.text)
r=s.get(B+'/api/ghost?source=me',headers=H); chk('ghost endpoint',r.status_code==200 and 'ghost' in r.json(),r.text[:200])
r=s.get(B+'/shop'); chk('shop has power-ups','Power-ups' in r.text and 'Special' in r.text)
r=requests.get(B+'/leaderboard'); chk('dogs board on public page','Dogs dodged' in r.text)
a,_=login('admin@whiskerdash.test','Admin#12345')
r=a.get(B+'/admin/seasons'); chk('admin seasons page',r.status_code==200 and 'End this season' in r.text,r.status_code)
print('smoke: %d ok, %d failed'%(ok,bad))

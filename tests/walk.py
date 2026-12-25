import urllib.request as R, urllib.parse as P, http.cookiejar as C, json, re, html, csv, io, sys
import xml.dom.minidom as X
B=next((a for a in sys.argv[1:] if a.startswith("http")),"http://127.0.0.1:9527"); n=[0,0]
def check(t,ok,got=""):
    n[0 if ok else 1]+=1; print(("PASS  " if ok else "FAIL  ")+t+("" if ok else "   got: "+str(got)[:400]))
class NoR(R.HTTPRedirectHandler):
    def redirect_request(self,*a): return None
def client(user=None):
    o=R.build_opener(R.HTTPCookieProcessor(C.CookieJar())); o.addheaders=[("User-Agent","walk")]
    if user:
        o.open(B+"/wp-login.php").read(); o.open(B+"/wp-login.php",P.urlencode({"log":user,"pwd":"password","wp-submit":"Log In","testcookie":"1"}).encode()).read()
    return o
def get(o,u):
    try: r=o.open(u if u.startswith("http") else B+u,timeout=40); return r.status,r.read()
    except R.HTTPError as e: return e.code,e.read()
def probe(p): return json.loads(get(client(),"/?probe="+p+"&as=1")[1])
def post(o,u,d,files=None):
    if files is None: data=P.urlencode(d,doseq=True).encode(); h={}
    else:
        b="xxBOUNDARYxx"; data=b""
        for k,v in d.items(): data+=f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
        for k,(fn,ty,body) in files.items(): data+=f'--{b}\r\nContent-Disposition: form-data; name="{k}"; filename="{fn}"\r\nContent-Type: {ty}\r\n\r\n'.encode()+body+b"\r\n"
        data+=f"--{b}--\r\n".encode(); h={"Content-Type":"multipart/form-data; boundary="+b}
    try: r=o.open(R.Request(u if u.startswith("http") else B+u,data,h),timeout=40); return r.status,r.read().decode("utf-8","replace"),r.url
    except R.HTTPError as e: return e.code,e.read().decode("utf-8","replace"),u
s=probe("seed"); E="/wp-admin/admin.php?page=coco-form-lite-entries"; PO="/wp-admin/admin-post.php"
adm=client("admin"); vis=client()
def page(u): st,b=get(adm,u); return b.decode("utf-8","replace")
def nonce(h): return re.search(r'name="cfl_bulk_nonce" value="([^"]+)"',h).group(1)
def text(h): return re.sub(r"\s+"," ",html.unescape(re.sub(r"<script.*?</script>|<[^>]+>"," ",h,flags=re.S)))
def told(h): m=re.search(r'<div class="cfl-error"[^>]*>(.*?)</div>',h,re.S); return "visitor told: "+html.unescape(m.group(1) if m else "no form")
def notice(h): m=re.search(r'<div class="notice notice-(\w+) is-dismissible"><p>(.*?)</p>',h); return m and (m.group(1),html.unescape(m.group(2)))
h=page(E); tabs=re.findall(r'>(Inbox|Email failed|Spam|Trash) <span class="count">\((\d+)\)',h)
check("folder counts",dict(tabs)=={"Inbox":"3","Email failed":"1","Spam":"2","Trash":"0"},tabs)
check("inbox shows no spam","Win Big" not in h and "Marco Rossi" in h)
h=page(E+"&folder=spam"); check("spam folder: both, with the reason","Contains «casino bonus»" in html.unescape(h) and "the sender was asked to correct it" in h)
check("hostile text is escaped in the list","<img src=x" not in h and "onerror=alert(1)&gt;" not in h.replace("&quot;","") or "<img src=x" not in h)
h=page(E+f"&view={s['d']}"); check("spam detail: warning, one Not spam button, no raw markup","Held as possible spam" in h and h.count('value="notspam:')==1 and "<img src=x" not in h)
# Not spam
st,h,u=post(adm,PO,{"action":"cfl_bulk_action","back":"entry","folder":"spam","cfl_bulk_nonce":nonce(h),"cfl_one":f"notspam:{s['d']}"})
check("Not spam: back on the entry, says what happened",notice(h)==("success","Moved to the inbox: 1. Emailed: 1.") and f"view={s['d']}" in u,(notice(h),u))
z=probe("state"); check("in the inbox, mailed once",z["entries"][str(s['d'])][:2]==["private","1"] and len(z["mails"])==1,z)
st,h2,u=post(adm,PO,{"action":"cfl_bulk_action","back":"entry","folder":"spam","cfl_bulk_nonce":nonce(h),"cfl_one":f"notspam:{s['d']}"}); check("the same request again changes nothing",notice(h2)==("warning","Moved to the inbox: 0. Emailed: 0. Not changed: 1.") and len(probe("state")["mails"])==1,notice(h2))
# marked by hand after it was mailed
h=page(E+f"&view={s['d']}"); act=lambda a,h: post(adm,PO,{"action":"cfl_bulk_action","back":"entry","cfl_bulk_nonce":nonce(h),"cfl_one":f"{a}:{s['d']}"}); act("spam",h); h=page(E+f"&view={s['d']}"); t=text(h)
check("marked by hand, already mailed: it does not say «not emailed» or offer to email it","Marked as spam by hand" in t and "not emailed" not in t and "email it" not in t,t[:600]); act("notspam",h)
check("and back: still one mail",len(probe("state")["mails"])==1)
# failed mail
h=page(E+"&folder=failed"); check("failed mail is listed with Send again","Blerina Kola" in h and f'value="resend:{s["c"]}"' in h)
st,h,u=post(adm,PO,{"action":"cfl_bulk_action","folder":"failed","cfl_bulk_nonce":nonce(h),"cfl_one":f"resend:{s['c']}"}); check("sent again, list is empty now",notice(h)==("success","Emailed: 1.") and "No failed emails" in h,(notice(h),text(h)[-300:]))
# bulk: trash + restore from spam keeps the folder
h=page(E+"&folder=spam"); ids=re.findall(r'name="entry_ids\[\]" value="(\d+)"',h); k=ids[0]
h=page(E); st,h,u=post(adm,PO,{"action":"cfl_bulk_action","folder":"inbox","cfl_bulk_nonce":nonce(h),"bulk_action":"trash","entry_ids[]":[s['a'],s['b'],999999]}); check("trash counts what it really did",notice(h)==("success","Moved to the trash: 2. Not changed: 1."),notice(h))
h=page(E+"&folder=trash"); st,h,u=post(adm,PO,{"action":"cfl_bulk_action","folder":"trash","cfl_bulk_nonce":nonce(h),"bulk_action":"restore","entry_ids[]":[s['a'],s['b']]}); z=probe("state")["entries"]; check("restore puts them back in the inbox",notice(h)==("success","Restored: 2.") and z[str(s['a'])][0]==z[str(s['b'])][0]=="private",(notice(h),z))
h=page(E+f"&view={k}"); n0=nonce(h); post(adm,PO,{"action":"cfl_bulk_action","folder":"spam","cfl_bulk_nonce":n0,"bulk_action":"trash","entry_ids[]":[k]}); post(adm,PO,{"action":"cfl_bulk_action","folder":"trash","cfl_bulk_nonce":n0,"cfl_one":f"restore:{k}"}); check("spam restored from the trash is still spam",probe("state")["entries"][k][0]=="cfl_spam")
st,h,u=post(adm,PO,{"action":"cfl_bulk_action","folder":"inbox","cfl_bulk_nonce":n0,"bulk_action":"trash","entry_ids[]":[s['form']]}); check("an id that is not an entry is left alone","Not changed: 1" in (notice(h) or("",""))[1] and get(vis,s["page"])[0]==200)
# rights
ed=client("ed"); st,h=get(ed,E); check("editor cannot open entries",st==403,st)
st,h,u=post(ed,PO,{"action":"cfl_bulk_action","cfl_bulk_nonce":n0,"cfl_one":f"notspam:{k}"}); check("editor cannot release, visitor neither",("Forbidden" in h or st in(403,500)) and probe("state")["entries"][k][0]=="cfl_spam",(st,h[:200]))
post(vis,PO,{"action":"cfl_bulk_action","cfl_bulk_nonce":n0,"cfl_one":f"notspam:{k}"}); st,h,u=post(adm,PO,{"action":"cfl_bulk_action","cfl_one":f"notspam:{k}"}); check("admin without the nonce is refused",st==403 and probe("state")["entries"][k][0]=="cfl_spam",st)
# exports
h=page(E); L={m.group(1):html.unescape(m.group(0)[6:-1]) for m in re.finditer(r'href="[^"]*action=cfl_export_(csv|excel|pdf_html)[^"]*"',h)}
raw=get(adm,L["csv"])[1]; rows=list(csv.reader(io.StringIO(raw.decode("utf-8-sig")),doublequote=True)); v={(r[0],r[4]):r[5] for r in rows[1:]}
check("CSV: UTF-8 mark, 6 columns everywhere, no spam",raw[:3]==b"\xef\xbb\xbf" and all(len(r)==6 for r in rows) and k not in {r[0] for r in rows})
got=v[(str(s['a']),"message")]; check("CSV: quotes, backslash and letters survive, formula defused",got.startswith("'=HYPERLINK") and '"quoted\\"' in got and "ëç" in got and "<500 & more" in got,got)
check("CSV: both choices",v[(str(s['b']),"office")]=="Tirana, Albania, Rome",v.get((str(s['b']),"office")))
raw=get(adm,L["excel"])[1]
try: d=X.parseString(raw); cells=[c.firstChild.data if c.firstChild else "" for c in d.getElementsByTagNameNS("urn:schemas-microsoft-com:office:spreadsheet","Data")]; ns=d.documentElement.getElementsByTagName("Data")[0].getAttributeNS("urn:schemas-microsoft-com:office:spreadsheet","Type"); check("Excel: valid XML, typed cells, text intact",ns=="String" and any("quoted\\" in c and "<500 & more" in c for c in cells),[c for c in cells if "quoted" in c])
except Exception as e: check("Excel: valid XML",False,repr(e))
# visitor: plain POST with a real file, held
h=get(vis,s["page"])[1].decode(); F=re.search(r'<form class="cfl-form".*?</form>',h,re.S).group(0); d={html.unescape(a):html.unescape(b) for a,b in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"',F)}
hp=re.search(r'name="(cfl_[0-9a-f]{12})"',F).group(1); d.update({hp:"","first_name":"Held Person","email":"held@example.al","message":"about a casino bonus in our contract","_cfl_sid":"walk-0123456789abcdef"})
import time; time.sleep(4)
st,h,u=post(vis,s["page"],d,{"doc":("offer.txt","text/plain",b"real text")}); z=probe("state"); new=max(map(int,z["entries"])); check("visitor with a file: thanked, held, file kept","cfl_sent=" in u and "has been sent" in h and z["entries"][str(new)]==["cfl_spam","0",[True]],(told(h),u,z["entries"][str(new)]))
h=page(E+f"&view={new}"); m0=len(z["mails"]); post(adm,PO,{"action":"cfl_bulk_action","back":"entry","folder":"spam","cfl_bulk_nonce":nonce(h),"cfl_one":f"notspam:{new}"}); h=page(E+f"&view={new}"); check("released with its file","offer.txt" in h and len(probe("state")["mails"])==m0+1)
n1=nonce(h); post(adm,PO,{"action":"cfl_bulk_action","folder":"inbox","cfl_bulk_nonce":n1,"bulk_action":"delete","entry_ids[]":[new]}); check("deleted for good",str(new) not in probe("state")["entries"])
# the database refuses the file list
def send(m):
    h=get(vis,s["page"])[1].decode(); F=re.search(r'<form class="cfl-form".*?</form>',h,re.S).group(0); d={html.unescape(a):html.unescape(b) for a,b in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"',F)}; d.update({re.search(r'name="(cfl_[0-9a-f]{12})"',F).group(1):"","first_name":"File Person","email":"file@example.al","message":m,"_cfl_sid":"walk-"+str(time.time())}); time.sleep(4)
    return post(vis,s["page"],d,{"doc":("offer.txt","text/plain",b"real text")})
z0=probe("state"); get(client(),"/?probe=refuse&as=1&key=_cfl_uploaded_files")
st,h,u=send("a casino bonus with a file"); z=probe("state"); check("held, file list not stored: the visitor is told, nothing half left","could not be saved" in h and "cfl_sent=" not in u and z["entries"]==z0["entries"] and z["files"]==z0["files"],(told(h),u,z["files"],z0["files"],len(z["entries"]),len(z0["entries"])))
st,h,u=send("a real question with a file"); z=probe("state"); check("normal, file list not stored: the mail carries the file, no orphan stays","cfl_sent=" in u and len(z["mails"])==len(z0["mails"])+1 and z["mails"][-1][1]==1 and z["entries"]==z0["entries"] and z["files"]==z0["files"],(u,z["mails"][-1:],z["files"],z0["files"]))
get(client(),"/?probe=refuse&as=1&key=_cfl_sent"); st,h,u=send("mailed, but the note of it is refused"); get(client(),"/?probe=refuse&as=1&key="); z=probe("state"); q=max(z["entries"],key=int); m1=len(z["mails"])
h=page(E+"&folder=failed"); check("«Not known»: listed so, no quick button","Not known" in h and f'value="resend:{q}"' not in h and z["entries"][q][1]=="")
st,h2,u=post(adm,PO,{"action":"cfl_bulk_action","folder":"failed","cfl_bulk_nonce":nonce(h),"bulk_action":"resend","entry_ids[]":[q]}); check("in bulk it is left alone",notice(h2)==("warning","Emailed: 0. Not changed: 1.") and len(probe("state")["mails"])==m1,notice(h2))
h=page(E+f"&view={q}"); check("its page warns next to the button","It is not known whether this message was emailed" in text(h) and 'name="seen" value="unknown"' in h)
st,h,u=post(adm,PO,{"action":"cfl_bulk_action","back":"entry","seen":"unknown","cfl_bulk_nonce":nonce(h),"cfl_one":f"resend:{q}"}); check("from there it is sent",notice(h)==("success","Emailed: 1.") and len(probe("state")["mails"])==m1+1,notice(h))
# export
x=re.search(r'href="([^"]*cfl_export[^"]*)"',page("/wp-admin/admin.php?page=coco-form-lite")); x=html.unescape(x.group(1)) if x else ""; probe("upper"); st,b=get(adm,x) if x else (0,b"{}"); m=json.loads(b or b"{}").get("form",{}).get("meta",{}) if st==200 else {}; check("the exported form has its line above the title",m.get("_cfl_upper_title")=="Upper" and m.get("_cfl_upper_title_icon","").endswith("i.png"),(st,x,sorted(m)))
# who sees what on the form's own screen
fid=re.search(r"form_id=(\d+)",x).group(1) if x else "0"; u=f"/wp-admin/post.php?action=edit&post={fid}"; a=page(u); b=get(ed,u)[1].decode("utf-8","replace"); check("the test email: offered to the admin, not to an editor, who may not send it",'id="cfl-test-send"' in a and 'id="cfl-shortcode"' in b and 'id="cfl-test-send"' not in b,(len(a),len(b)))
# settings
h=page("/wp-admin/admin.php?page=coco-form-lite-settings"); inp=lambda name:(re.findall(r'<input[^>]*name="'+name+r'"[^>]*>',h) or [""])[0]; check("settings show the two new options","checked=" in inp("spam_digest") and 'value="30"' in inp("spam_retention_days"),inp("spam_digest")+inp("spam_retention_days"))
f=dict(re.findall(r'<input type="(?:text|number|password|hidden)" id="[^"]*" name="([^"]+)" value="([^"]*)"',h)); f.update({"cfl_settings_nonce":re.search(r'name="cfl_settings_nonce" value="([^"]+)"',h).group(1),"forbidden_words":"casino bonus","spam_retention_days":"7","rate_limit_enabled":"1"}); post(adm,"/wp-admin/admin.php?page=coco-form-lite-settings",f); h=page("/wp-admin/admin.php?page=coco-form-lite-settings"); check("saved: summary off, 7 days",'name="spam_retention_days" value="7"' in h and not re.search(r'name="spam_digest" value="1" +checked',h))
print(f"summary: passed {n[0]} failed {n[1]}")

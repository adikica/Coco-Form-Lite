import re,sys,io,threading,json
src=io.open(sys.argv[1],encoding="utf-8").read().split('s=probe("seed")')[0]; exec(src)
s=probe("seed"); E="/wp-admin/admin.php?page=coco-form-lite-entries"; PO="/wp-admin/admin-post.php"
a,b=client("admin"),client("admin")
def nonce(o): return re.search(r'name="cfl_bulk_nonce" value="([^"]+)"',get(o,E)[1].decode()).group(1)
na,nb=nonce(a),nonce(b)
def race(act,i):
    out=[None,None]; gate=threading.Barrier(2)
    def go(k,o,n): gate.wait(); out[k]=post(o,PO,{"action":"cfl_bulk_action","cfl_bulk_nonce":n,"cfl_one":f"{act}:{i}"})[2].split("cfl_did=")[-1]
    t=[threading.Thread(target=go,args=x) for x in((0,a,na),(1,b,nb))]; [x.start() for x in t]; [x.join() for x in t]; return out
r=race("notspam",s["d"]); z=probe("state"); check("two people press Not spam together: one mail, in the inbox",len(z["mails"])==1 and z["entries"][str(s["d"])][:2]==["private","1"],(r,z)); print("      ",r)
r=race("resend",s["c"]); z=probe("state"); check("two people press Send again together: one mail",len(z["mails"])==2 and z["entries"][str(s["c"])][1]=="1",(r,z)); print("      ",r)

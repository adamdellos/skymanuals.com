"""Refresh src/pdfmeta.json: page count, size and cover text of every hosted PDF (read from the live site).
Usage: python3 -I tools/pdfmeta.py   (needs pypdf)
"""
import json,urllib.parse,subprocess,os,re,sys,concurrent.futures as cf
import pypdf
import tempfile
os.chdir(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
m=json.load(open('src/manuals.json')); b=json.load(open('src/bulletins.json'))
hs=sorted({it['href'][len('download/'):] for s in m['sections'] for g in s['groups'] for it in g['items']+g.get('more',[]) if it.get('kind')=='download' and it['href'].lower().endswith('.pdf')})
hs+=sorted({x['file'] for mk in b['makers'] for x in mk['bulletins'] if x.get('file')})
D=tempfile.mkdtemp()+'/'
def one(h):
    f=D+re.sub(r'[^A-Za-z0-9]','_',h)
    u='https://www.skymanuals.com/download/'+urllib.parse.quote(h)
    try:
        subprocess.run(['curl','-sf','-A','Mozilla/5.0 SkyManualsTest pdfmeta','-o',f,u],check=True,timeout=600)
        r=pypdf.PdfReader(f); n=len(r.pages); txt=''
        for i in range(min(3,n)):
            try: txt+=' '+(r.pages[i].extract_text() or '')
            except Exception: pass
            if len(txt)>1500: break
        txt=re.sub(r'\s+',' ',txt).strip()[:1500]
        txt=txt.replace('\u2014','-')  # no em dashes anywhere on the site
        t=(r.metadata or {}).get('/Title') if r.metadata else None
        return h,{'pages':n,'bytes':os.path.getsize(f),'title':str(t) if t else '','text':txt}
    except Exception as e:
        return h,{'error':str(e)[:200]}
    finally:
        try: os.remove(f)
        except OSError: pass
out={}
with cf.ThreadPoolExecutor(4) as ex:
    for h,v in ex.map(one,hs): out[h]=v; print(h, v.get('pages'), v.get('error',''), flush=True)
res={'_about':'Facts read from each hosted PDF (page count, size, cover text) for the manual pages. Refresh with tools/pdfmeta.py after adding or replacing a PDF.'}
for k,v in sorted(out.items()):
    if 'error' in v or not k.lower().endswith('.pdf'): continue
    res[k]={'pages':v['pages'],'bytes':v['bytes'],'text':v['text'][:900]}
json.dump(res,open('src/pdfmeta.json','w'),indent=1,ensure_ascii=False)
print('wrote src/pdfmeta.json',len(res)-1)

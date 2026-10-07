# Vectorise le logo « سراج / SIRAJ » depuis brand/reference-login-hd.jpg (flamme + livre + mot) -> siraj-paths.json. Usage : python3 -I trace.py  (pip install pillow numpy scipy potracer)
import os, numpy as np, potrace, json
from PIL import Image, ImageFilter
from scipy import ndimage as ndi
SRC=os.path.join(os.path.dirname(os.path.abspath(__file__)),'reference-login-hd.jpg')
im=Image.open(SRC).convert('RGB')
def gold_mask(box, scale=5, thr=42, grid=None):
    c=im.crop(box).resize(((box[2]-box[0])*scale,(box[3]-box[1])*scale),Image.LANCZOS).filter(ImageFilter.GaussianBlur(scale*0.22))
    a=np.asarray(c).astype(int); r,g,b=a[...,0],a[...,1],a[...,2]
    m=((r-b)>thr)&(r>110)
    if grid:  # grille du calendrier : traits gris clair (peu saturés), dessinés en or comme le reste du logo
        gx0,gy0,gx1,gy1=[(v-o)*scale for v,o in zip(grid,(box[0],box[1],box[0],box[1]))]
        sub=np.zeros_like(m); sub[gy0:gy1,gx0:gx1]=(r[gy0:gy1,gx0:gx1]>105)
        m=m|sub
    return m
def keep_big(m, min_area):
    lab,n=ndi.label(m,structure=np.ones((3,3)))
    sizes=ndi.sum(m,lab,range(1,n+1)); keep=np.zeros_like(m)
    for i,s in enumerate(sizes,1):
        if s>=min_area: keep|=(lab==i)
    return keep
def trace(m):
    bm=potrace.Bitmap(~m)
    pl=bm.trace(turdsize=40,turnpolicy=potrace.POTRACE_TURNPOLICY_MINORITY,alphamax=1.1,opticurve=True,opttolerance=0.5)
    d=[]
    for curve in pl:
        s=curve.start_point; d.append('M%.1f %.1f'%(s.x,s.y))
        for seg in curve.segments:
            if seg.is_corner: d.append('L%.1f %.1f L%.1f %.1f'%(seg.c.x,seg.c.y,seg.end_point.x,seg.end_point.y))
            else: d.append('C%.1f %.1f %.1f %.1f %.1f %.1f'%(seg.c1.x,seg.c1.y,seg.c2.x,seg.c2.y,seg.end_point.x,seg.end_point.y))
        d.append('Z')
    return ' '.join(d)
out={}
for name,box,minarea in [('mark',(500,30,740,275),5*5*40),('word',(430,272,800,360),5*5*25)]:
    m=keep_big(gold_mask(box,grid=(622,163,688,219) if name=='mark' else None),minarea); h,w=m.shape
    ys,xs=np.where(m); x0,x1,y0,y1=xs.min(),xs.max(),ys.min(),ys.max()
    m=m[y0:y1+1,x0:x1+1]
    out[name]={'d':trace(m),'w':int(m.shape[1]),'h':int(m.shape[0])}
    pass
    print(name,out[name]['w'],out[name]['h'],len(out[name]['d']))
json.dump(out,open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'siraj-paths.json'),'w'))

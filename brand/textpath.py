import sys, uharfbuzz as hb
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.boundsPen import BoundsPen

def text_path(fontfile, text, direction, script, lang, size, variations=None):
    data = open(fontfile,'rb').read()
    face = hb.Face(data); font = hb.Font(face)
    if variations: font.set_variations(variations)
    buf = hb.Buffer(); buf.add_str(text); buf.direction = direction; buf.script = script; buf.language = lang
    hb.shape(font, buf, {"kern": True, "liga": True})
    tt = TTFont(fontfile)
    if variations:
        from fontTools.varLib.instancer import instantiateVariableFont
        tt = instantiateVariableFont(tt, variations)
    gs = tt.getGlyphSet(); order = tt.getGlyphOrder(); upm = tt['head'].unitsPerEm; k = size/upm
    x = 0; pen = SVGPathPen(gs); items=[]
    for info, pos in zip(buf.glyph_infos, buf.glyph_positions):
        name = order[info.codepoint]
        tp = TransformPen(pen, (k,0,0,-k,(x+pos.x_offset)*k,-pos.y_offset*k))
        gs[name].draw(tp); x += pos.x_advance
    bp = BoundsPen(gs)
    x=0
    for info, pos in zip(buf.glyph_infos, buf.glyph_positions):
        name = order[info.codepoint]
        tp = TransformPen(bp, (k,0,0,-k,(x+pos.x_offset)*k,-pos.y_offset*k)); gs[name].draw(tp); x += pos.x_advance
    return pen.getCommands(), bp.bounds, x*k

if __name__=='__main__':
    F='/tmp/claude-0/-home-user-da3m/f654c905-91d6-5f78-82ac-0d9badf08a66/scratchpad/fonts/'
    ar, abox, aw = text_path(F+'Amiri.ttf','دعم','rtl','Arab','ar',200)
    la, lbox, lw = text_path(F+'Fraunces.ttf','da3m','ltr','Latn','fr',200,{'opsz':144,'wght':800}) if False else (None,None,None)
    print(abox, aw)
    open('/tmp/ar.txt','w').write(ar)

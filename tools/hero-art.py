# Sinh minh hoạ isometric cho trang đăng nhập: python3 tools/hero-art.py → ghi đè phần <svg> trong resources/views/components/hero-art.blade.php
import math
S=30                      # kích thước một ô
CX, CY = 250, 250         # gốc toạ độ trên SVG
c30, s30 = math.cos(math.pi/6), math.sin(math.pi/6)

def P(x,y,z):
    return (CX + (x-y)*c30*S, CY + (x+y)*s30*S - z*S)

def poly(pts, style, extra=''):
    return '<polygon points="%s" style="%s"%s/>' % (' '.join('%.1f,%.1f' % p for p in pts), style, extra)

def shade(var, pct):
    return 'fill: color-mix(in srgb, var(%s) %d%%, #000)' % (var, pct)

def cuboid(x,y,z,w,d,h,top,left=None,right=None):
    left = left or shade(top.split('var(')[1].split(')')[0] if 'var(' in top else '--border', 78)
    right = right or shade(top.split('var(')[1].split(')')[0] if 'var(' in top else '--border', 62)
    T=[P(x,y,z+h),P(x+w,y,z+h),P(x+w,y+d,z+h),P(x,y+d,z+h)]
    L=[P(x,y+d,z+h),P(x+w,y+d,z+h),P(x+w,y+d,z),P(x,y+d,z)]   # mặt trước-trái
    R=[P(x+w,y,z+h),P(x+w,y+d,z+h),P(x+w,y+d,z),P(x+w,y,z)]   # mặt trước-phải
    return poly(L,left)+poly(R,right)+poly(T,top)

out=[]
# Bóng đổ của bệ
out.append('<ellipse cx="%.1f" cy="%.1f" rx="180" ry="36" style="fill: var(--text); opacity: .06"/>' % (P(3.1,2.2,0)[0], P(3.1,2.2,0)[1]+62))
# Bệ
out.append('<g class="iso-base">'+cuboid(0,0,-0.5,6.2,4.4,0.5,'fill: var(--surface-3)','fill: var(--border)','fill: var(--border-strong)')+'</g>')
# Lưới mảnh trên bệ
grid=[]
for i in range(1,7):
    a,b=P(i,0,0),P(i,4.4,0); grid.append('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>'%(*a,*b))
for i in range(1,5):
    a,b=P(0,i,0),P(6.2,i,0); grid.append('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>'%(*a,*b))
out.append('<g style="stroke: var(--border-strong); stroke-width: .6; opacity: .7">'+''.join(grid)+'</g>')

# Cột 3D: tăng dần, vẽ từ xa tới gần (x+y nhỏ trước)
PANEL_SLOT=True
# Hàng sau: kỳ trước (màu trung tính); hàng trước: kỳ này (màu nhấn), tăng dần
bars=[(0.5+i*1.1,0.5,h,'--series-5') for i,h in enumerate([1.9,1.5,2.4,2.1,2.9])]
bars+=[(0.5+i*1.1,2.4,h,'--accent') for i,h in enumerate([0.8,1.3,1.9,2.6,3.4])]
bars.sort(key=lambda b: b[0]+b[1])
out.append('__PANEL__')
for i,(x,y,h,var) in enumerate(bars):
    out.append('<g class="iso-bar" style="animation-delay:%dms">%s</g>' % (200+i*70, cuboid(x,y,0,0.8,0.8,h,'fill: var(%s)'%var)))

# Thẻ đứng phía sau-trái bệ (mặt phẳng x = hằng), biểu đồ đường đi lên sang phải
card=[]
px0,cz=-0.5,1.6
Y0,Y1,H,T=4.2,0.2,2.6,0.14        # trải từ y=4.2 (trái) tới y=0.2 (phải)
def V(t,pz): return P(px0+T,Y0-t,cz+pz)   # t: 0 → (Y0-Y1) đi sang phải-lên
L=Y0-Y1
front=[V(0,H),V(L,H),V(L,0),V(0,0)]
topf=[P(px0,Y0,cz+H),P(px0,Y1,cz+H),P(px0+T,Y1,cz+H),P(px0+T,Y0,cz+H)]
side=[P(px0,Y0,cz+H),P(px0+T,Y0,cz+H),P(px0+T,Y0,cz),P(px0,Y0,cz)]
card.append(poly(topf,'fill: var(--border-strong)'))
card.append(poly(side,'fill: var(--border-strong)'))
card.append(poly(front,'fill: var(--surface-2); stroke: var(--border-strong); stroke-width: 1'))
pts=[(0.4,0.4),(1.0,0.7),(1.6,0.6),(2.2,1.2),(2.8,1.1),(3.4,1.7),(3.7,2.1)]
area=' '.join('%.1f,%.1f'%V(t,pz) for t,pz in pts+[(3.7,0.25),(0.4,0.25)])
line=' '.join('%.1f,%.1f'%V(t,pz) for t,pz in pts)
card.append('<polygon points="%s" style="fill: var(--accent); opacity: .16"/>' % area)
card.append('<polyline points="%s" style="fill:none; stroke: var(--accent); stroke-width: 2.5; stroke-linejoin: round; stroke-linecap: round"/>' % line)
for t,pz in pts[1:]:
    x,y=V(t,pz); card.append('<circle cx="%.1f" cy="%.1f" r="2.8" style="fill: var(--surface); stroke: var(--accent); stroke-width: 1.5"/>'%(x,y))
panel_svg='<g class="iso-float f1">'+''.join(card)+'</g>'

# Vòng tròn chia phần (phải trên), có độ dày
ox,oy=P(8.4,-0.8,3.8)
rx,ry=46,26.5
ring=['<ellipse cx="%.1f" cy="%.1f" rx="%d" ry="%.1f" style="fill:none; stroke: color-mix(in srgb, var(--series-3) 62%%, #000); stroke-width: 14"/>'%(ox,oy+9,rx,ry)]
circ=2*math.pi*math.sqrt((rx*rx+ry*ry)/2)
segs=[('--series-3',.42),('--series-4',.26),('--series-1',.2),('--series-6',.12)]
off=0
for var,f in segs:
    ring.append('<ellipse cx="%.1f" cy="%.1f" rx="%d" ry="%.1f" pathLength="100" style="fill:none; stroke: var(%s); stroke-width: 14; stroke-dasharray: %.2f %.2f; stroke-dashoffset: %.2f"/>'%(ox,oy,rx,ry,var,f*100-0.8,100-f*100+0.8,-off))
    off+=f*100
out.append('<g class="iso-float f2">'+''.join(ring)+'</g>')

# Khối lập phương nhỏ trôi nổi
out.append('<g class="iso-float f3">'+cuboid(4.4,-3.4,4.6,0.7,0.7,0.7,'fill: var(--series-6)')+'</g>')
out.append('<g class="iso-float f2">'+cuboid(-0.6,5.6,1.2,0.55,0.55,0.55,'fill: var(--series-3)')+'</g>')
out.append('<g class="iso-float f1">'+cuboid(8.0,2.2,1.4,0.5,0.5,0.5,'fill: var(--series-4)')+'</g>')

out=[panel_svg if o=='__PANEL__' else o for o in out]
xs=[];ys=[]
import re
for m in re.finditer(r'(-?\d+\.\d),(-?\d+\.\d)', ''.join(out)):
    xs.append(float(m.group(1))); ys.append(float(m.group(2)))
xs+= [ox-rx-10, ox+rx+10]; ys += [oy-ry-10, oy+ry+20]
minx,maxx,miny,maxy=min(xs)-16,max(xs)+16,min(ys)-24,max(ys)+70
svg='<svg viewBox="%.0f %.0f %.0f %.0f" xmlns="http://www.w3.org/2000/svg" class="iso-art" aria-hidden="true">%s</svg>'%(minx,miny,maxx-minx,maxy-miny,''.join(out))
import pathlib
p = pathlib.Path(__file__).resolve().parent.parent / 'resources/views/components/hero-art.blade.php'
s_old = p.read_text()
p.write_text(s_old[:s_old.index('<svg')] + svg + '\n')
print(len(svg), minx,miny,maxx-minx,maxy-miny)

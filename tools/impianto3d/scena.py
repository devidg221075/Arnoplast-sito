"""Ricostruzione 3D dell'impianto antigrandine per la testata di Agricoltura (Blender/Cycles). Vedi README.md."""
import bpy, gzip, json, math, sys, os, time
import numpy as np
from math import sin, cos, pi, exp, radians, tan, atan
HERE = os.path.dirname(os.path.abspath(__file__)); T = HERE + '/tex/'
rng = np.random.default_rng(11); U = rng.uniform
# coordinate: x di lato, y in alto, z verso chi guarda (come nella prova web), convertite qui in Blender
def B(p): p = np.asarray(p, float); return np.stack([p[..., 0], -p[..., 2], p[..., 1]], -1)
ROW, STEP, TOP, DEEP, NR = 3.6, 7.0, 4.0, 105.0, 5
XS = [(i + .5) * ROW for i in range(-NR, NR)]; NETY = TOP + .1666; HALF = ROW / 2 - .05
gutter = lambda z: 3.3 + .42 * np.exp(z / 1.6)

bpy.ops.wm.read_factory_settings(use_empty=True)
sc = bpy.context.scene; col = sc.collection

# ---------- materiali
class N:
    def __init__(s, name):
        s.m = bpy.data.materials.new(name)
        if not s.m.node_tree: s.m.use_nodes = True
        s.t = s.m.node_tree; s.t.nodes.clear(); s.out = s.n('ShaderNodeOutputMaterial')
    def n(s, kind, **kw):
        x = s.t.nodes.new(kind); ins = kw.pop('i', {})
        for k, v in kw.items(): setattr(x, k, v)
        for k, v in ins.items(): s.set(x.inputs[k], v)
        return x
    def set(s, sock, v):
        if isinstance(v, bpy.types.NodeSocket): s.t.links.new(v, sock)
        elif isinstance(v, bpy.types.Node): s.t.links.new(v.outputs[0], sock)
        else: sock.default_value = v
    def math(s, op, a, b=0., c=0.): x = s.n('ShaderNodeMath', operation=op); s.set(x.inputs[0], a); s.set(x.inputs[1], b); s.set(x.inputs[2], c); return x.outputs[0]
    def mix(s, f, a, b, mode='MIX'):
        x = s.n('ShaderNodeMix', data_type='RGBA', blend_type=mode); s.set(x.inputs[0], f); s.set(x.inputs[6], a); s.set(x.inputs[7], b); return x.outputs[2]
    def img(s, f, vec, data=False, **kw):
        im = bpy.data.images.load(T + f, check_existing=True); im.colorspace_settings.name = 'Non-Color' if data else 'sRGB'
        return s.n('ShaderNodeTexImage', image=im, i={'Vector': vec}, **kw).outputs[0]
    def noise(s, vec, scale, detail=4., rough=.55): return s.n('ShaderNodeTexNoise', i={'Vector': vec, 'Scale': scale, 'Detail': detail, 'Roughness': rough}).outputs[0]
    def ramp(s, f, a, b, lo=0., hi=1.): return s.n('ShaderNodeMapRange', i={0: f, 1: a, 2: b, 3: lo, 4: hi}).outputs[0]
    def bump(s, h, dist, st=1.): return s.n('ShaderNodeBump', i={'Height': h, 'Distance': dist, 'Strength': st}).outputs[0]
    def pbsdf(s, **i): return s.n('ShaderNodeBsdfPrincipled', i={k.replace('_', ' '): v for k, v in i.items()}).outputs[0]
    def done(s, sh): s.set(s.out.inputs[0], sh); return s.m
def hexc(h): r = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]; return tuple(c / 12.92 if c < .04045 else ((c + .055) / 1.055) ** 2.4 for c in r) + (1.,)
def rgbmul(n, c, v): return n.mix(1., c, n.n('ShaderNodeCombineColor', i={0: v, 1: v, 2: v}).outputs[0], 'MULTIPLY')
def pos(n): return n.n('ShaderNodeNewGeometry').outputs['Position']

def plastic(name, c, rough=.42, dust=.12):
    n = N(name); p = pos(n); nz = n.n('ShaderNodeSeparateXYZ', i={0: n.n('ShaderNodeNewGeometry').outputs['Normal']}).outputs[2]
    d = n.math('MULTIPLY', n.math('MULTIPLY', n.ramp(n.noise(p, 38, 6), .4, .75), n.ramp(nz, .1, 1., .25, 1.)), dust)
    return n.done(n.pbsdf(Base_Color=n.mix(d, hexc(c), hexc('9a8f7d')), Roughness=n.ramp(n.noise(p, 90), .3, .7, rough - .06, rough + .12), Normal=n.bump(n.noise(p, 2600, 2), .00006)))
black = plastic('plastica nera', '121314'); grey = plastic('plastica grigia', '8f9592', .5, .1); rubber = plastic('rondella', '17181a', .55); green = plastic('fascetta', '1b1c1d', .5)
def metal(name, c, r):
    n = N(name); p = pos(n); return n.done(n.pbsdf(Base_Color=n.mix(n.ramp(n.noise(p, 160, 5), .35, .7), hexc(c), hexc('7f8488')), Metallic=1., Roughness=n.ramp(n.noise(p, 420, 5), .3, .7, r - .08, r + .14), Normal=n.bump(n.noise(p, 900, 4), .00008)))
zinc = metal('zincato', 'd3d6d8', .3); steel = metal('fune', 'b9bdc0', .36)
n = N('tirante rosso'); red = n.done(n.pbsdf(Base_Color=hexc('b30d13'), Roughness=.45))
n = N('corda'); p = pos(n); cord = n.done(n.pbsdf(Base_Color=n.mix(n.ramp(n.noise(p, 900, 2), .62, .66), hexc('131416'), hexc('5d6064')), Roughness=.85, Normal=n.bump(n.noise(p, 1500, 2), .0004)))
n = N('orlo'); hem = n.done(n.pbsdf(Base_Color=hexc('10131a'), Roughness=.8))

n = N('cemento'); tc = n.n('ShaderNodeTexCoord').outputs['Object']; pp = n.n('ShaderNodeMapping', i={0: tc, 3: (1.6, 1.6, 1.6)}).outputs[0]
cc = n.img('concrete_wall_006.jpg', pp, projection='BOX', projection_blend=.2); ch = n.img('concrete_wall_006_d.jpg', pp, True, projection='BOX', projection_blend=.2)
z = n.n('ShaderNodeSeparateXYZ', i={0: pos(n)}).outputs[2]; pores = n.ramp(n.n('ShaderNodeTexVoronoi', i={'Vector': tc, 'Scale': 95.}).outputs[0], .05, .16)
cc = n.mix(.72, cc, hexc('c9c4b6')); cc = rgbmul(n, cc, n.ramp(n.noise(n.n('ShaderNodeMapping', i={0: tc, 3: (9., 9., .8)}).outputs[0], 2.2, 6), .3, .75, 1.12, .74)); cc = rgbmul(n, cc, n.ramp(pores, 0, 1, .5, 1.)); cc = n.mix(n.ramp(z, .5, 0., 0., .55), cc, hexc('6f5a41'))
concrete = n.done(n.pbsdf(Base_Color=cc, Roughness=.88, Normal=n.bump(n.math('ADD', n.math('MULTIPLY', ch, .6), n.math('MULTIPLY', pores, .7)), .0012)))

n = N('corteccia'); tc = n.n('ShaderNodeTexCoord').outputs['Object']; mp = n.n('ShaderNodeMapping', i={0: tc, 3: (5., 5., 2.2)}).outputs[0]
bark = n.done(n.pbsdf(Base_Color=rgbmul(n, n.mix(.35, n.img('bark_willow.jpg', mp, projection='BOX', projection_blend=.3), hexc('7d6b55')), 1.), Roughness=.9, Normal=n.bump(n.img('bark_willow_d.jpg', mp, True, projection='BOX', projection_blend=.3), .006)))

n = N('foglia'); uv = n.n('ShaderNodeUVMap').outputs[0]; g = n.n('ShaderNodeNewGeometry'); s3 = n.n('ShaderNodeSeparateXYZ', i={0: uv}); u, v = s3.outputs[0], s3.outputs[1]
rnd = g.outputs['Random Per Island']; ob = n.n('ShaderNodeObjectInfo').outputs['Random']
au = n.math('ABSOLUTE', u); rib = n.ramp(au, .015, .05, 1., 0.); vein = n.ramp(n.math('ABSOLUTE', n.math('SUBTRACT', n.math('FRACT', n.math('SUBTRACT', n.math('MULTIPLY', v, 7.), n.math('MULTIPLY', au, 3.4))), .5)), .0, .09, .8, 0.); veins = n.math('MAXIMUM', rib, vein)
base = n.n('ShaderNodeValToRGB', i={0: rnd}); e = base.color_ramp.elements; e[0].color = hexc('3f6a22'); e[1].color = hexc('86ab45'); e[1].position = .96; x = e.new(.5); x.color = hexc('57842c')
lc = n.mix(n.math('MULTIPLY', veins, .35), base.outputs[0], hexc('a9bf6d')); lc = n.mix(n.math('MULTIPLY', g.outputs['Backfacing'], .45), lc, hexc('8fa56e')); lc = rgbmul(n, lc, n.ramp(ob, 0, 1, .82, 1.12)); lc = n.mix(n.ramp(n.noise(pos(n), 14, 5), .63, .75, 0., .35), lc, hexc('8a8a35'))
fr = n.pbsdf(Base_Color=lc, Roughness=.38, Normal=n.bump(veins, .0006)); fr.node.inputs['Specular IOR Level'].default_value = .4
tr = n.n('ShaderNodeBsdfTranslucent', i={0: n.mix(.5, lc, hexc('9cc428'))}); leafm = n.done(n.n('ShaderNodeMixShader', i={0: .38, 1: fr, 2: tr}).outputs[0])
n = N('mela'); p = n.n('ShaderNodeTexCoord').outputs['Object']; nz = n.n('ShaderNodeSeparateXYZ', i={0: n.n('ShaderNodeNewGeometry').outputs['Normal']})
blush = n.math('ADD', n.ramp(n.math('ADD', nz.outputs[0], nz.outputs[2]), -.9, .7, 0., .75), n.ramp(n.noise(n.n('ShaderNodeMapping', i={0: p, 3: (60., 60., 9.)}).outputs[0], 1.6, 5), .35, .7, -.25, .4)); apple = n.done(n.pbsdf(Base_Color=n.mix(blush, hexc('b9b548'), hexc('9c1a1c')), Roughness=.3))
n = N('erba'); s3 = n.n('ShaderNodeSeparateXYZ', i={0: n.n('ShaderNodeUVMap').outputs[0]}); g = n.n('ShaderNodeNewGeometry'); ob = n.n('ShaderNodeObjectInfo').outputs['Random']
gc = n.n('ShaderNodeValToRGB', i={0: n.math('ADD', n.math('MULTIPLY', g.outputs['Random Per Island'], .75), n.math('MULTIPLY', ob, .25))}); e = gc.color_ramp.elements; e[0].color = hexc('38561c'); e[1].color = hexc('b0a868'); e[1].position = .97; x = e.new(.55); x.color = hexc('5b7a2c'); x = e.new(.84); x.color = hexc('7f9640')
gg = rgbmul(n, gc.outputs[0], n.ramp(s3.outputs[1], 0., .7, .45, 1.1)); grassm = n.done(n.n('ShaderNodeMixShader', i={0: .3, 1: n.pbsdf(Base_Color=gg, Roughness=.5), 2: n.n('ShaderNodeBsdfTranslucent', i={0: gg})}).outputs[0])

n = N('terreno'); p = pos(n); sx = n.n('ShaderNodeSeparateXYZ', i={0: p}).outputs[0]
d = n.math('MULTIPLY', n.math('ABSOLUTE', n.math('SUBTRACT', n.math('FRACT', n.math('ADD', n.math('DIVIDE', sx, ROW), .5)), .5)), 2.)  # 0 a centro interfila, 1 sul filare
soil = n.ramp(n.math('ADD', d, n.math('MULTIPLY', n.math('SUBTRACT', n.noise(p, 3.1, 7, .65), .5), .55)), .56, .68)
mp = n.n('ShaderNodeMapping', i={0: p, 3: (.62, .62, .62)}).outputs[0]
sc1 = n.mix(.55, n.img('dirt_floor.jpg', mp), n.img('forrest_ground_01.jpg', n.n('ShaderNodeMapping', i={0: p, 3: (.4, .4, .4)}).outputs[0])); sc1 = rgbmul(n, n.mix(.45, sc1, hexc('6b4f37')), .72); sy = n.n('ShaderNodeSeparateXYZ', i={0: p}).outputs[1]; soil = n.math('MULTIPLY', soil, n.ramp(sy, 104., 108., 1., 0.)); gr = rgbmul(n, n.mix(.78, n.img('leafy_grass.jpg', n.n('ShaderNodeMapping', i={0: p, 3: (.5, .5, .5)}).outputs[0]), hexc('5f7a34')), .8)
ground = n.done(n.pbsdf(Base_Color=rgbmul(n, n.mix(soil, gr, sc1), n.ramp(n.noise(p, .7), .3, .7, .82, 1.12)), Roughness=.95, Normal=n.bump(n.math('ADD', n.img('dirt_floor_d.jpg', mp, True), n.math('MULTIPLY', n.noise(p, 24, 8, .7), .8)), .035)))
n = N('zolla'); p = pos(n); clod = n.done(n.pbsdf(Base_Color=n.mix(n.noise(p, 30), hexc('5a4330'), hexc('8d6f50')), Roughness=1., Normal=n.bump(n.noise(p, 160, 6), .004)))

n = N('rete'); s3 = n.n('ShaderNodeSeparateXYZ', i={0: n.n('ShaderNodeUVMap').outputs[0]})  # uv in metri: maglia vera, circa 4 x 8 mm
dens = n.n('ShaderNodeAttribute', attribute_name='dens').outputs['Fac']
line = lambda s, step, w: n.math('LESS_THAN', n.math('FRACT', n.math('DIVIDE', s, step)), n.math('MULTIPLY', dens, w / step))
hit = n.math('MAXIMUM', line(s3.outputs[0], .0080, .00115), line(s3.outputs[1], .0042, .00072))
yarn = n.n('ShaderNodeMixShader', i={0: .3, 1: n.pbsdf(Base_Color=hexc('1f2838'), Roughness=.45), 2: n.n('ShaderNodeBsdfTranslucent', i={0: hexc('36486a')})}).outputs[0]
net = n.done(n.n('ShaderNodeMixShader', i={0: hit, 1: n.n('ShaderNodeBsdfTransparent').outputs[0], 2: yarn}).outputs[0])

# ---------- geometria
def mesh(name, v, f, mat, uv=None, smooth=True, blender=False, link=True):
    me = bpy.data.meshes.new(name); v = np.asarray(v, float); me.from_pydata((v if blender else B(v)), [], [tuple(int(k) for k in q) for q in f]) if not isinstance(f, np.ndarray) else fast(me, v if blender else B(v), f)
    if uv is not None: l = me.uv_layers.new(name='UVMap'); idx = np.zeros(len(me.loops), np.int32); me.loops.foreach_get('vertex_index', idx); l.data.foreach_set('uv', np.asarray(uv, np.float32)[idx].ravel())
    me.polygons.foreach_set('use_smooth', np.full(len(me.polygons), smooth)); me.materials.append(mat); me.update(); o = bpy.data.objects.new(name, me)
    if link: col.objects.link(o)
    return o
def fast(me, v, f):
    k = f.shape[1]; me.vertices.add(len(v)); me.vertices.foreach_set('co', v.astype(np.float32).ravel()); me.loops.add(f.size); me.loops.foreach_set('vertex_index', f.astype(np.int32).ravel())
    me.polygons.add(len(f)); me.polygons.foreach_set('loop_start', np.arange(0, f.size, k, dtype=np.int32)); me.update(calc_edges=True); me.validate()
class Bag:
    def __init__(s): s.v, s.f, s.uv, s.n = [], [], [], 0
    def add(s, v, f, uv=None): v = np.asarray(v, float); s.v.append(v); s.f.append(np.asarray(f, int) + s.n); s.uv.append(np.zeros((len(v), 2)) if uv is None else np.asarray(uv, float)); s.n += len(v)
    def make(s, name, mat, **k):
        if len({f.shape[1] for f in s.f}) > 1: s.f = [f if f.shape[1] == 3 else np.concatenate([f[:, [0, 1, 2]], f[:, [0, 2, 3]]]) for f in s.f]
        return mesh(name, np.concatenate(s.v), np.concatenate(s.f), mat, np.concatenate(s.uv), **k)
def grid(nu, nv):
    a = np.arange(nv)[:, None] * (nu + 1) + np.arange(nu)[None]; return np.stack([a, a + 1, a + nu + 2, a + nu + 1], -1).reshape(-1, 4)
def tube(bag, pts, r, seg=8):
    pts = np.asarray(pts, float); k = len(pts); r = np.broadcast_to(np.asarray(r, float), (k,)); t = np.gradient(pts, axis=0); t /= np.linalg.norm(t, axis=1, keepdims=True) + 1e-12
    ref = np.array([0, 1, 0.]) if abs(t[0][1]) < .8 else np.array([1, 0, 0.]); a = np.cross(t, ref); a /= np.linalg.norm(a, axis=1, keepdims=True) + 1e-12; b = np.cross(t, a)
    q = np.linspace(0, 2 * pi, seg, endpoint=False); v = pts[:, None] + r[:, None, None] * (a[:, None] * np.cos(q)[None, :, None] + b[:, None] * np.sin(q)[None, :, None])
    i = np.arange(k - 1)[:, None] * seg; j = np.arange(seg)[None]; j2 = (j + 1) % seg; bag.add(v.reshape(-1, 3), np.stack([i + j, i + j2, i + seg + j2, i + seg + j], -1).reshape(-1, 4))
def strand(bag, a, b, R, n=6, pitch=.05, seg=7):  # fune a trefoli
    a, b = np.array(a, float), np.array(b, float); L = np.linalg.norm(b - a); t = (b - a) / L; ref = np.array([0, 1, 0.]) if abs(t[1]) < .8 else np.array([1, 0, 0.]); u = np.cross(t, ref); u /= np.linalg.norm(u); w = np.cross(t, u); s = np.linspace(0, L, int(L / pitch * 14) + 2)
    for k in range(n): q = s / pitch * 2 * pi + k * 2 * pi / n; tube(bag, a + s[:, None] * t + R * .64 * (np.cos(q)[:, None] * u + np.sin(q)[:, None] * w), R * .36, seg)
def rbox(bag, c, sx, sy, sz, rot=None, b=.12):  # parallelepipedo smussato
    s = np.array([sx, sy, sz]) / 2; e = min(s) * b * 2; vs, fs = [], [];
    import itertools
    P = [];
    for sg in itertools.product((-1, 1), repeat=3):
        sg = np.array(sg)
        for ax in range(3): d = s - e; d[ax] = s[ax]; P.append(sg * d)
    P = np.array(P); import bmesh; bm = bmesh.new(); [bm.verts.new(p) for p in P]; h = bmesh.ops.convex_hull(bm, input=bm.verts); bm.verts.index_update(); f = [[v.index for v in q.verts] for q in bm.faces]; bm.free()
    P = P if rot is None else P @ np.array(rot).T; bag.add(P + np.array(c), np.array([[q[0], q[i], q[i + 1]] for q in f for i in range(1, len(q) - 1)]))
def rx(a): return np.array([[1, 0, 0], [0, cos(a), -sin(a)], [0, sin(a), cos(a)]])
def ry(a): return np.array([[cos(a), 0, sin(a)], [0, 1, 0], [-sin(a), 0, cos(a)]])
def rz(a): return np.array([[cos(a), -sin(a), 0], [sin(a), cos(a), 0], [0, 0, 1]])

def scatter(child, P, yaw, tiltx, tilty, scale):  # copie leggere: una faccia per ogni copia
    P = B(np.asarray(P, float)); k = len(P); yaw, tx, ty, s = [np.broadcast_to(np.asarray(a, float), (k,)) for a in (yaw, tiltx, tilty, scale)]
    X = np.stack([np.cos(yaw), np.sin(yaw), 0 * yaw], -1); Y = np.stack([-np.sin(yaw), np.cos(yaw), 0 * yaw], -1); Z = np.array([0, 0, 1.])
    Zt = Z + X * tx[:, None] + Y * ty[:, None]; Zt /= np.linalg.norm(Zt, axis=1, keepdims=True); X = np.cross(Y, Zt); X /= np.linalg.norm(X, axis=1, keepdims=True); Y = np.cross(Zt, X); h = (s / 2)[:, None]
    v = np.stack([P - h * X - h * Y, P + h * X - h * Y, P + h * X + h * Y, P - h * X + h * Y], 1).reshape(-1, 3); o = mesh('copie ' + child.name, v, np.arange(4 * k).reshape(-1, 4), child.data.materials[0], blender=True, smooth=False)
    o.instance_type = 'FACES'; o.use_instance_faces_scale = True; o.show_instancer_for_render = False; o.show_instancer_for_viewport = False; child.parent = o; return o

# pianta di melo in parete
def tree(seed, nleaf):
    global U; r = np.random.default_rng(seed); u = r.uniform; W, L = Bag(), Bag(); h = u(2.85, 3.1); s = np.linspace(0, 1, 16); c = np.stack([.05 * np.sin(s * 5 + seed) * s, -.05 + h * s, .05 * np.cos(s * 4 + seed) * s], -1); tube(W, c, .031 * (1 - s) ** .7 + .006, 12); shoots = []
    for y in np.sort(u(.62, 2.75, 30)):
        a = u(0, 2 * pi); l = u(.4, .75) * (1.25 - y / 3.6); k = np.linspace(0, 1, 9); base = np.array([np.interp(y, c[:, 1], c[:, j]) for j in range(3)]); d = np.array([cos(a) * .55, 0, sin(a)])
        q = base + k[:, None] * d * l + np.stack([0 * k, .22 * l * k - .2 * l * k ** 2.4, 0 * k], -1) + np.cumsum(r.normal(0, .008, (9, 3)), 0); tube(W, q, .011 * (1 - k) + .003, 7); shoots.append(q)
        for m in range(r.integers(2, 5)):
            i = r.integers(2, 8); e = q[i]; dd = d * u(.2, .7) + r.normal(0, .5, 3); dd[1] = abs(dd[1]) * .8 + .15; dd /= np.linalg.norm(dd); l2 = u(.12, .34); k2 = np.linspace(0, 1, 6); q2 = e + k2[:, None] * dd * l2 + np.stack([0 * k2, -.12 * l2 * k2 ** 2, 0 * k2], -1); tube(W, q2, .0042 * (1 - k2) + .0014, 5); shoots.append(q2)
    ns, nw = 7, 2; t = np.linspace(0, 1, ns + 1); wid = np.sin(pi * t ** .82) ** .8 * .5; wid[-1] = 0.004; F = grid(2 * nw, ns)
    lens = np.array([np.linalg.norm(q[-1] - q[0]) for q in shoots]); pick = r.choice(len(shoots), nleaf, p=lens / lens.sum())
    for i in pick:
        q = shoots[i]; k = r.beta(1.6, 1.1) * (len(q) - 1); j = min(int(k), len(q) - 2); p = q[j] + (q[j + 1] - q[j]) * (k - j); ax = q[-1] - q[0]; ax /= np.linalg.norm(ax); a = u(0, 2 * pi)
        out = np.array([cos(a), u(-.1, .7), sin(a)]) + ax * .7; out /= np.linalg.norm(out); side = np.cross(out, [0, 1, 0]); side /= np.linalg.norm(side) + 1e-9; nor = np.cross(side, out); side = side * cos(rl := r.normal(0, .5)) + nor * sin(rl); nor = np.cross(side, out)
        Lf = u(.05, .082); wf = Lf * u(.55, .7); droop = u(.15, .9); fold = u(.12, .45); x = np.linspace(-1, 1, 2 * nw + 1); g = np.zeros((ns + 1, 2 * nw + 1, 3)); wv = u(0, 6)
        for m in range(ns + 1): lift = np.abs(x) * wid[m] * wf * fold + .0025 * np.sin(m * 1.7 + wv) * np.abs(x); g[m] = p + out * .02 + out * (t[m] * Lf) - np.array([0, 1, 0]) * droop * Lf * t[m] ** 2 * .6 + side * (x * wid[m] * wf)[:, None] + nor * lift[:, None]
        L.add(g.reshape(-1, 3), F, np.stack([np.tile(x * .5, ns + 1), np.repeat(t, 2 * nw + 1)], -1));
    A = Bag(); t = np.linspace(0, pi, 15); pr = np.stack([np.sin(t) * (1 + .1 * np.cos(t)), -np.cos(t) * .92 - .16 * np.exp(-(t / .35) ** 2) * -1 - .2 * np.exp(-((pi - t) / .4) ** 2)], -1)
    for i in r.choice(len(shoots), 26, replace=False):
        q = shoots[i]; R = u(.029, .039); c0 = q[-1] - np.array([0, R * 1.35, 0]); a = np.linspace(0, 2 * pi, 20, endpoint=False); v = np.array([[c0[0] + R * p[0] * cos(k), c0[1] + R * p[1], c0[2] + R * p[0] * sin(k)] for p in pr for k in a]); i0 = np.arange(14)[:, None] * 20; j = np.arange(20)[None]
        A.add(v, np.stack([i0 + j, i0 + 20 + j, i0 + 20 + (j + 1) % 20, i0 + (j + 1) % 20], -1).reshape(-1, 4), np.tile([[u(), 0]], (300, 1))); tube(W, [q[-1], c0 + [0, R * .7, 0]], .0013, 5)
    return W.make(f'legno{seed}', bark), L.make(f'foglie{seed}', leafm), A.make(f'mele{seed}', apple)

VIEW = {'cap': 3, 'filare': 1, 'rete': 2, 'intero': 0}
def build():
    t0 = time.time()
    # terreno
    g = 260; xs = np.sign(np.linspace(-1, 1, g)) * np.abs(np.linspace(-1, 1, g)) ** 2.2 * 60; zs = 9 - np.linspace(0, 1, g) ** 2 * 170; X, Z = np.meshgrid(xs, zs); f = np.abs((X / ROW + .5) % 1 - .5) * 2
    Y = .035 * np.clip((f - .5) * 3, 0, 1) - .03 * np.exp(-((f - .33) / .12) ** 2) + .012 * np.sin(X * 5.1 + Z * 2.3) * np.sin(Z * 3.7 - X); Y -= .035; mesh('terreno', np.stack([X, Y, Z], -1).reshape(-1, 3), grid(g - 1, g - 1), ground)
    # colline lontane
    for d, h, c in ((300, 17, '5f7f8c'), (190, 7, '26351f')):
        n = N('colline'); m = n.done(n.pbsdf(Base_Color=rgbmul(n, hexc(c), n.ramp(n.noise(pos(n), .09, 9, .7), .3, .7, .7, 1.15)), Roughness=1.)); s = np.linspace(-1, 1, 500); y = h * (.6 + .25 * np.sin(s * 9 + d) + .12 * np.sin(s * 23 + d)) + (.9 * rng.normal(0, 1, 500) + .8 * np.sin(s * 210) * np.sin(s * 57)) * (d < 250)
        mesh('colline', np.concatenate([np.stack([s * 420, y * 0 - 3, y * 0 - d], -1), np.stack([s * 420, y, y * 0 - d - 8], -1)]), grid(499, 1), m)
    # pali, copripali semplici, Qubo in dettaglio
    pb = Bag(); b = .008; sx, sz = .0405, .038; pr = [(-sx + b, -sz), (sx - b, -sz), (sx, -sz + b), (sx, sz - b), (sx - b, sz), (-sx + b, sz), (-sx, sz - b), (-sx, -sz + b)]; hh = np.linspace(-.1, TOP + .13, 12); v = np.array([[x, y, z] for y in hh for x, z in pr]); i = np.arange(11)[:, None] * 8; j = np.arange(8)[None]; pb.add(v, np.stack([i + j, i + (j + 1) % 8, i + 8 + (j + 1) % 8, i + 8 + j], -1).reshape(-1, 4)); pole = pb.make('palo', concrete, smooth=False)
    P = np.array([[x, 0, z] for x in XS for z in np.arange(0, -DEEP - .1, -STEP)]); off = np.where((P[:, 0] == ROW / 2) & (P[:, 2] == 0), 0, 1); scatter(pole, P, 0, rng.normal(0, .006, len(P)) * off, rng.normal(0, .006, len(P)) * off, 1.)
    parts = json.load(gzip.open(HERE + '/qubo.json.gz')); caps = []
    for q in parts:
        v = np.array(q['p']).reshape(-1, 3) / 1000; f = np.array(q['i'] if q['i'] else range(len(v))).reshape(-1, 3); v = v[:, [2, 1, 0]] * np.array([1, 1, -1.]); mat = black if q['n'] == 'cap' else rubber if 'gomma' in q['n'] else zinc
        o = mesh(q['n'], v + np.array([ROW / 2, TOP, 0]), f, mat);
        if q['n'].startswith('zinco'): o.data.set_sharp_from_angle(angle=radians(30))
        if q['n'] == 'gomma': o.data.set_sharp_from_angle(angle=radians(50))
    far = Bag();
    prof = [(.046, 0), (.0575, .112), (.0575, .118), (.052, .138), (.034, .154), (.0, .16)]; q = np.linspace(0, 2 * pi, 32, endpoint=False); sq = 1 / (np.abs(np.cos(q)) ** 5 + np.abs(np.sin(q)) ** 5) ** .2; v = np.array([[r * sq[k] * cos(q[k]), y, r * sq[k] * sin(q[k])] for r, y in prof for k in range(32)]); i = np.arange(5)[:, None] * 32; j = np.arange(32)[None]; far.add(v, np.stack([i + j, i + 32 + j, i + 32 + (j + 1) % 32, i + (j + 1) % 32], -1).reshape(-1, 4)); fc = far.make('copripalo', black); scatter(fc, P[off == 1] + [0, TOP, 0], 0, 0, 0, 1.)
    # fili
    st, cb, hb, rb = Bag(), Bag(), Bag(), Bag(); yr, yt = TOP + .1572, TOP + .1758; hx = ROW / 2 + .0086; Rf = .0026
    for x in XS:
        near = x == ROW / 2
        if near: strand(st, [hx, yr, .5], [hx, yr, -3], Rf); tube(st, [[hx, yr, -3], [hx, yr, -DEEP]], Rf)
        else: tube(st, [[x + .0086, yr, .5], [x + .0086, yr, -DEEP]], Rf)
    for z in np.arange(0, -DEEP - .1, -STEP):
        if z == 0: strand(st, [ROW / 2 - 2.2, yt, .0086], [ROW / 2 + 2.6, yt, .0086], Rf); tube(st, [[XS[0] - 2, yt, .0086], [ROW / 2 - 2.2, yt, .0086]], Rf); tube(st, [[ROW / 2 + 2.6, yt, .0086], [-XS[0] + 2, yt, .0086]], Rf)
        else: tube(st, [[XS[0] - 2, yt, z], [-XS[0] + 2, yt, z]], Rf)
    # teli con pieghe
    def roof(x, s, uu, z):
        y = NETY + (gutter(z) - NETY) * uu - .10 * np.sin(pi * uu) * (.75 + .25 * np.sin(z * .9 + x)) * np.minimum(1, -z / 1.5 + .1); w = np.zeros_like(y)
        for k, (a, fz, sl) in enumerate(((.010, 9., 1.2), (.006, 21., -2.), (.0035, 47., 3.), (.016, 2.3, .6))): w += a * np.sin(z * fz + sl * uu * 3 + x * 7 + s * 2 + k + 1.3 * np.sin(z * .8 * (k + 1)))
        return y + w * np.clip(uu * 4, 0, 1) * (.5 + .5 * np.sin(pi * np.clip(uu, 0, 1)) + .4 * uu)
    nb = Bag(); dn = []
    for x in XS:
        for s in (-1, 1):
            near = abs(x + s) < 5; nv = 1500 if near else 300; vv = np.linspace(0, 1, nv + 1); zz = .02 - DEEP * vv ** 1.5; uu = np.linspace(0, 1, 25); UU, ZZ = np.meshgrid(uu, zz); v = np.stack([x + s * HALF * UU, roof(x, s, UU, ZZ), ZZ], -1); nb.add(v.reshape(-1, 3), grid(24, nv), np.stack([UU * HALF * 1.13, ZZ], -1).reshape(-1, 2)); dn.append(1 + .35 * np.exp(-((1 - UU) / .05) ** 2).ravel())
            z = .02 - DEEP * np.linspace(0, 1, 400) ** 1.7; tube(hb, np.stack([0 * z + x + s * HALF, roof(x, s, 1. + 0 * z, z), z], -1), .0042, 6)
    # testate raccolte a ventaglio
    for x in XS:
        G = np.array([x - .34, 2.32, -.12]); near = abs(x) < 4; nu, nv = (420, 60) if near else (140, 30); ss, vv = np.linspace(-1, 1, nu + 1), np.linspace(0, 1, nv + 1) ** .85; S, V = np.meshgrid(ss, vv); a = np.abs(S); zt = -.12
        ty = roof(x, 1, a, zt + 0 * a) - .012; X = x + S * HALF; X = X + (G[0] + S * .03 - X) * V - S * .13 * np.sin(pi * V) * a; Y = ty + (G[1] - ty) * V; pl = .5 + .5 * V; Zz = zt + .055 * np.sin(pi * V ** .8) * (np.sin(S * 34 + x) + .5 * np.sin(S * 71 + 2 * x) + .3 * np.sin(S * 13)) * .5 + .012 * np.sin(S * 90) * V
        nb.add(np.stack([X, Y, Zz], -1).reshape(-1, 3), grid(nu, nv), np.stack([S * HALF, Y], -1).reshape(-1, 2)); dn.append((1.25 + 2.6 * V ** 1.3).ravel())
        for s in (-1, 1): v = np.linspace(0, 1, 30); ty0 = roof(x, 1, np.array([1.]), np.array([zt]))[0] - .012; ex = x + s * HALF; tube(hb, np.stack([ex + (G[0] + s * .03 - ex) * v - s * .13 * np.sin(pi * v), ty0 + (G[1] - ty0) * v, zt + 0 * v], -1), .005, 7)
        k = np.linspace(0, 1, 150 if near else 40)
        for q0 in range(5): q = q0 * 2 * pi / 5 + k * 26; rr = .017 * (1 - .35 * k) * (1 + .15 * np.sin(k * 60 + q0)); tube(cb, np.stack([G[0] - .09 * k + rr * np.cos(q), G[1] + .05 - .95 * k, G[2] + .3 * k + rr * np.sin(q)], -1), .0135 * (1 - .3 * k), 9)
        a0, a1, a2, a3 = [G + d for d in ([-.09, -.9, .3], [-.115, -1.55, .5], [-.14, -2.05, .66], [-.16, -2.4, .78])]; strand(st, a0, a1, .005, pitch=.05) if near else tube(st, [a0, a1], .005); tube(rb, [a1, a2], .017, 14); tube(st, [a2, a3], .007, 10); tube(st, [a1 - (a2 - a1) * .06, a1 + (a2 - a1) * .02], .02, 12); tube(st, [a2 - (a2 - a1) * .02, a2 + (a2 - a1) * .05], .02, 12)
    o = nb.make('rete', net); at = o.data.attributes.new('dens', 'FLOAT', 'POINT'); at.data.foreach_set('value', np.concatenate(dn).astype(np.float32))
    # placchette Resia/Riva sulla gronda, moschettoni ed elastici
    pbk = Bag(); W2, D2 = .15, .046
    for xm in [(XS[i] + XS[i + 1]) / 2 for i in range(len(XS) - 1)]:
        for z in np.arange(-.45, -40, -.875):
            y = float(gutter(z)); det = abs(xm) < 1 and z > -8
            if not det: rbox(pbk, [xm, y - .004, z], W2, .012, D2); continue
            c = np.array([xm, y - .002, z]); rbox(pbk, c + [0, .004, 0], W2, .003, D2, b=.3)  # fondo
            for dz in (-D2 / 2, -.004, D2 / 2): rbox(pbk, c + [0, -.002, dz], W2, .012, .0026, b=.2)
            for dx in np.linspace(-W2 / 2, W2 / 2, 9): rbox(pbk, c + [dx, -.002, 0], .0026, .012, D2, b=.2)
            for dx, dz in ((-.055, .011), (-.018, .011), (.018, .011), (.055, .011), (-.037, -.013), (.037, -.013)): rbox(pbk, c + [dx, -.003, dz], .011, .009, .009, b=.25)
            for dx in (-.05, .05): tube(pbk, [c + [dx, -.009, -.006], c + [dx, .008, -.006]], .007, 16)
    for x in XS:
        for s in (-1, 1):
            if not XS[0] <= x + s * HALF <= XS[-1]: continue
            for z in np.arange(-1.75, -36, -3.5):
                a = np.array([x + s * (HALF - .015), float(roof(x, s, np.array(1.), np.array(z))) - .012, z]); b = np.array([x + s * .012, yr - .006, z]); d = (b - a) / np.linalg.norm(b - a); k = np.linspace(0, 1, 24)[:, None]; tube(cb, a + d * .06 + (b - a - d * .12) * k - np.array([0, .03, 0]) * np.sin(pi * k), .0040, 9)
                for e0, dd in ((a, d), (b, -d)):  # moschettone: anello allungato e corpo
                    n1 = np.cross(dd, [0, 0, 1.]); n1 /= np.linalg.norm(n1); q = np.linspace(.35, 2 * pi - .1, 26); tube(pbk, e0 + dd * .022 + (np.cos(q)[:, None] * dd * -.022 + np.sin(q)[:, None] * np.array([0, 0, 1.]) * .0115), .0032, 7); tube(pbk, np.array([e0 + dd * .04, e0 + dd * .055, e0 + dd * .078]), np.array([.005, .0082, .0065]), 10)
    # fili di sostegno, tubo di irrigazione con gancio, fascette
    irr = Bag()
    for x in XS:
        for y in (.62, .86, 1.4, 2.2): tube(st, [[x + .045, y, 0], [x + .045, y, -DEEP]], .0013, 6)
        z = np.linspace(.0, -DEEP, 700); tube(irr, np.stack([0 * z + x + .045, .5 + .012 * np.cos(z * 2 * pi / .95 + 2.78), z], -1), .0085, 14)
    irr.make('tubo', black)
    for x in (-ROW / 2, ROW / 2):
        for z in np.arange(-.42, -20, -.95):
            X = x + .045; rbox(pbk, [X + .0035, .566, z], .003, .112, .012, b=.3)
            q = np.linspace(-.4, 3.6, 18); tube(pbk, np.stack([X + .0045 * np.sin(q) , .622 + .0045 * np.cos(q), 0 * q + z], -1), .0028, 6)
            q = np.linspace(-.3, 4.4, 24)
            for dz in (-.004, 0, .004): tube(pbk, np.stack([X + .0112 * np.cos(q - 1.2), .511 + .0112 * np.sin(q - 1.2) * -1, 0 * q + z + dz], -1), .0022, 6)
    # morsa sul telo e coprimorsetto con morsetto sulla fune
    gb, zb = Bag(), Bag(); c = np.array([ROW / 2 - .15, float(roof(ROW / 2, -1, np.array(.15 / HALF), np.array(-.33))) + .003, -.33]); R0 = rz(.4)
    rel = lambda *d: c + R0 @ np.array(d); rbox(gb, c, .070, .004, .115, R0, .3)
    for sz in (-1, 1): tube(cb, [rel(.028, .006, sz * .012), rel(.05, .008, sz * .014), rel(.085, .012, sz * .022), [hx - .010, yr + .001, c[2] + sz * .030], [hx - .004, yr + .0085, c[2] + sz * .031], [hx + .0055, yr + .007, c[2] + sz * .031], [hx + .008, yr - .002, c[2] + sz * .031], [hx + .001, yr - .008, c[2] + sz * .030]], .0042, 12)
    tube(cb, [[hx + .001, yr - .008, c[2] - .030], [hx + .001, yr - .0085, c[2]], [hx + .001, yr - .008, c[2] + .030]], .0042, 12); rbox(gb, rel(.040, .006, 0), .022, .011, .036, R0, .3)
    for dz in np.linspace(-.014, .014, 5): tube(gb, [rel(.031, .0118, dz), rel(.049, .0118, dz)], .0016, 6)
    def ring(w, l, r, n=48): q = np.linspace(0, 2 * pi, n, endpoint=False); e = 5; k = (np.abs(np.cos(q)) ** e + np.abs(np.sin(q)) ** e) ** (-1 / e); return np.stack([w * k * np.cos(q), l * k * np.sin(q)], -1)
    q = ring(.034, .0565, 0); q = np.concatenate([q, q[:2]]); tube(gb, np.array([rel(a, .005, b) for a, b in q]), .0032, 8)
    for a in np.linspace(0, 2 * pi, 12, endpoint=False): k = 1 / max(abs(cos(a)) / .033, abs(sin(a)) / .055); tube(gb, [rel(.012 * cos(a), .0045, .012 * sin(a)), rel(k * cos(a), .0045, k * sin(a))], .0017, 6)
    tube(gb, [rel(0, 0, 0), rel(0, .007, 0)], .0145, 28); tube(zb, [rel(0, .006, 0), rel(0, .0082, 0)], .0125, 30);
    def disc(bag, c0, ax, r, seg): tube(bag, [c0, c0 + ax * 1e-4], [r, 1e-5], seg)
    disc(zb, rel(0, .0082, 0), R0 @ np.array([0, 1, 0]), .0125, 30); tube(zb, [rel(0, .008, 0), rel(0, .0145, 0)], .0072, 6); disc(zb, rel(0, .0145, 0), R0 @ np.array([0, 1, 0]), .0072, 6)
    zc = .215; k = np.linspace(-.019, .019, 11); tube(pbk, np.stack([0 * k + hx, 0 * k + yr, zc + k], -1), np.array([.0068, .0095, .0095, .0095, .0088, .0088, .0088, .0095, .0095, .0095, .0068]), 24)
    k = np.linspace(0, 1, 16); r = np.where(k < .75, .0135, .0135 * np.sqrt(np.clip(1 - ((k - .75) / .25) ** 2, 0.002, 1))); tube(pbk, np.stack([0 * k + hx, yr - .004 - .043 * k, 0 * k + zc], -1), r, 26); rbox(pbk, [hx, yr - .0085, zc], .030, .0035, .034, b=.3); rbox(pbk, [hx, yr + .009, zc], .006, .004, .034, b=.3)
    zc = .30; q = np.linspace(0, pi, 20); tube(zb, np.concatenate([[[hx - .0065, yr - .026, zc]], np.stack([hx - .0065 * np.cos(q), yr + .001 + .0065 * np.sin(q), 0 * q + zc], -1), [[hx + .0065, yr - .026, zc]]]), .0026, 12); rbox(zb, [hx, yr - .0075, zc], .024, .009, .013, b=.35)
    for s in (-1, 1): tube(zb, [[hx + s * .0065, yr - .018, zc], [hx + s * .0065, yr - .0125, zc]], .0056, 6)
    gb.make('morsa', grey, smooth=False); zb.make('morsetto', zinc, smooth=True).data.set_sharp_from_angle(angle=radians(35)); st.make('fune', steel); cb.make('corda', cord); hb.make('orli', hem); rb.make('tirante', red); pbk.make('accessori', black).data.set_sharp_from_angle(angle=radians(35))
    # piante
    zs_ = [z for z in np.arange(-.75, -DEEP, -.95) if min(-z % STEP, STEP - (-z % STEP)) > .16]; Q = np.array([[x + U(-.02, .02), 0, z + U(-.06, .06)] for x in XS for z in zs_]); kind = rng.integers(0, 5, len(Q)); yaw = np.where(U(0, 1, len(Q)) > .5, 0, pi) ; sca = U(.93, 1.07, len(Q)); tx, ty = rng.normal(0, .018, (2, len(Q)))
    for k in range(5):
        for o in tree(k + 1, 3600): m = kind == k; scatter(o, Q[m], yaw[m], tx[m], ty[m], sca[m])
    # legacci: tubetto che chiude tronco e filo
    tb = Bag(); q = np.linspace(0, 2 * pi, 30)
    for x, _, z in Q[(np.abs(Q[:, 0]) < 3) & (Q[:, 2] > -14)]:
        for y in (.86, 1.4): tube(tb, np.stack([x + .010 + .050 * np.cos(q), y + .006 * np.sin(q), z + .046 * np.sin(q)], -1), .0046, 12); rbox(tb, [x - .030, y - .002, z + .036], .011, .021, .062, ry(-.75), .3)
    tb.make('legacci', green)
    # erba, trifoglio e zolle
    def clump(seed, n, hmin, hmax, rad):
        r = np.random.default_rng(seed); u = r.uniform; b = Bag(); t = np.linspace(0, 1, 6)
        for _ in range(n):
            a, a2 = u(0, 2 * pi, 2); rr = rad * u() ** .5; h = u(hmin, hmax); l = h * u(.2, .95); w = u(.0012, .0026) * (1 - t ** 2.2) + .0002; d = np.array([cos(a2), 0, sin(a2)]); sd = np.array([-d[2], 0, d[0]]); c = np.array([rr * cos(a), 0, rr * sin(a)]) + d * (l * t ** 2)[:, None] + np.array([0, 1, 0]) * (h * (t - .28 * t ** 3 * l / h))[:, None]
            b.add(np.stack([c - sd * w[:, None], c + sd * w[:, None]], 1).reshape(-1, 3), grid(1, 5), np.stack([np.tile([0, 1.], 6), np.repeat(t, 2)], -1))
        return b.make(f'erba{seed}', grassm)
    def lawn(x0, x1, z0, z1, dens, s0, s1, seeds, n, hmin, hmax, rad):
        k = int((x1 - x0) * (z0 - z1) * dens); x, z = U(x0, x1, k), U(z1, z0, k); f = np.abs((x / ROW + .5) % 1 - .5) * 2; keep = f + rng.normal(0, .07, k) + .06 * np.sin(z * 4 + x * 3) < .6; keep |= U(0, 1, k) < .1; keep &= ~((np.abs(f - .33) < .1) & (U(0, 1, k) < .35)); x, z = x[keep], z[keep]; w = rng.integers(0, len(seeds), len(x))
        for i, sd in enumerate(seeds): m = w == i; scatter(clump(sd, n, hmin, hmax, rad), np.stack([x[m], 0 * x[m] - .035, z[m]], -1), U(0, 2 * pi, m.sum()), rng.normal(0, .1, m.sum()), rng.normal(0, .1, m.sum()), U(s0, s1, m.sum()))
    lawn(-6, 6, 8, -9, 170, .6, 1.35, range(20, 25), 46, .035, .13, .075); lawn(-11, 11, -9, -34, 26, 1.1, 1.9, range(30, 33), 60, .04, .1, .13); lawn(-8, 8, -34, -95, 9, 1.8, 2.8, range(50, 52), 70, .04, .09, .13); lawn(-13, 13, 6, -9, 14, 1., 1.6, range(40, 42), 60, .04, .1, .13)
    import bmesh
    for sd in range(3):
        bm = bmesh.new(); bmesh.ops.create_icosphere(bm, subdivisions=3, radius=1.); r = np.random.default_rng(sd); k = r.normal(0, 1, (6, 3)) * 2
        for v in bm.verts: p = np.array(v.co); v.co *= 1 + .13 * sum(sin(p @ q + i) for i, q in enumerate(k)) * .6; v.co.z *= .62
        me = bpy.data.meshes.new(f'zolla{sd}'); bm.to_mesh(me); bm.free(); me.materials.append(clod); me.polygons.foreach_set('use_smooth', [True] * len(me.polygons)); o = bpy.data.objects.new(me.name, me); col.objects.link(o); c = 5200; x = np.round(U(-2, 2, c)) * ROW + ROW / 2 + rng.normal(0, .3, c); scatter(o, np.stack([x, 0 * x - .012, U(-14, 5, c)], -1), U(0, 6, c), 0, 0, .006 + .02 * U(0, 1, c) ** 4)
    print('scena', round(time.time() - t0), 's', flush=True)

def light(yaw_deg=-90):
    w = bpy.data.worlds.new('cielo'); sc.world = w
    if not w.node_tree: w.use_nodes = True
    t = w.node_tree; t.nodes.clear(); im = bpy.data.images.load(T + 'sky.hdr'); W, H = im.size; a = np.empty(W * H * 4, np.float32); im.pixels.foreach_get(a); a = a.reshape(H, W, 4)[..., :3].sum(-1); j, i = np.unravel_index(a.argmax(), a.shape); az = (.5 - (i + .5) / W) * 2 * pi; el = ((j + .5) / H - .5) * pi
    print('sole hdr az', round(math.degrees(az)), 'el', round(math.degrees(el)), flush=True)  # az: rotazione attorno a z, 0 = +x (convenzione di Blender)
    tc = t.nodes.new('ShaderNodeTexCoord'); mp = t.nodes.new('ShaderNodeMapping'); e = t.nodes.new('ShaderNodeTexEnvironment'); bg = t.nodes.new('ShaderNodeBackground'); o = t.nodes.new('ShaderNodeOutputWorld'); e.image = im
    mp.inputs[2].default_value[2] = az - radians(yaw_deg) if True else 0; t.links.new(tc.outputs['Generated'], mp.inputs[0]); t.links.new(mp.outputs[0], e.inputs[0]); t.links.new(e.outputs[0], bg.inputs[0]); t.links.new(bg.outputs[0], o.inputs[0]); bg.inputs[1].default_value = 1.

VIEWS = [dict(pos=(-.7, 1.75, 8.2), look=(.35, 2.62, -4), fov=42, dx=0, dyt=.06, f=9, foc=9), dict(pos=(.15, 1.45, 1.35), look=(1.85, 1., -1.1), fov=40, dx=.17, dyt=.16, f=3.2, foc=2.35),
         dict(pos=(-.35, 2.62, 1.), look=(.05, 3.42, -1.9), fov=40, dx=.12, dyt=.14, f=4, foc=2.5), dict(pos=(1.36, 4.42, .78), look=(1.8, 4.1, -.02), fov=36, dx=.15, dyt=.16, f=5.6, foc=.93, ft=1.72)]
def camera(v, w, h):
    from mathutils import Vector
    if 'cam' in bpy.data.objects: c = bpy.data.objects['cam']
    else: c = bpy.data.objects.new('cam', bpy.data.cameras.new('cam')); col.objects.link(c); sc.camera = c
    p, l = Vector(B(v['pos'])), Vector(B(v['look'])); c.location = p; c.rotation_euler = (l - p).to_track_quat('-Z', 'Y').to_euler(); d = c.data; tall = w / h < .8; d.sensor_fit = 'HORIZONTAL'; vf = radians(v['fov'] * (v.get('ft', 1.42) if tall else 1)); d.sensor_width = 36; d.angle_x = 2 * atan(tan(vf / 2) * w / h)
    d.shift_x = 0 if tall else -v['dx']; d.shift_y = -v['dyt'] * h / w if tall else 0; d.clip_start = .02; d.clip_end = 1500; d.dof.use_dof = True; d.dof.focus_distance = v['foc']; d.dof.aperture_fstop = v['f']
def setup(w, h, spp, exposure=0.):
    r = sc.render; r.engine = 'CYCLES'; r.resolution_x, r.resolution_y, r.resolution_percentage = w, h, 100; r.image_settings.file_format = 'PNG'; r.use_persistent_data = True; c = sc.cycles; c.device = 'CPU'; c.samples = spp; c.use_adaptive_sampling = True; c.adaptive_threshold = .03; c.use_denoising = True; c.denoiser = 'OPENIMAGEDENOISE'
    c.max_bounces = 7; c.diffuse_bounces = 3; c.glossy_bounces = 3; c.transmission_bounces = 4; c.transparent_max_bounces = 40; c.sample_clamp_indirect = 6; c.caustics_reflective = c.caustics_refractive = False; sc.view_settings.view_transform = 'AgX'; sc.view_settings.look = 'AgX - Medium High Contrast'; sc.view_settings.exposure = exposure
def shoot(path): sc.render.filepath = path; t = time.time(); bpy.ops.render.render(write_still=True); print(os.path.basename(path), round(time.time() - t), 's', flush=True)
if __name__ == '__main__':
    a = sys.argv; w, h, spp = int(a[1]), int(a[2]), int(a[3]); ids = [int(k) for k in a[4].split(',') if k]; tag = a[5]; build(); light(); setup(w, h, spp, .95)
    for i in ids: camera(VIEWS[i], w, h); shoot(f'{HERE}/{tag}{i}.png')

import os, re, json, glob, socket, subprocess, base64, time, hashlib, shutil

import utils.transport
import utils.session
def sh(*a):
    p = subprocess.run(a, capture_output=True, text=True, timeout=40)
    return p.returncode, (p.stdout + p.stderr).strip()

def read(f):
    try: return open(f, errors="replace").read(200000)
    except OSError: return ""

MARK = [("artisan","Laravel"),("wp-config.php","WordPress"),("composer.json","PHP"),("manage.py","Django"),
        ("requirements.txt","Python"),("pyproject.toml","Python"),("pom.xml","Java"),("build.gradle","Java"),("package.json","Node.js"),("spark","CodeIgniter"),("system/core/CodeIgniter.php","CodeIgniter"),
        ("Gemfile","Ruby"),("go.mod","Go"),("Cargo.toml","Rust"),("index.php","PHP"),("index.html","Static / built frontend")]
CONF = [".env","app/Config/Database.php","application/config/database.php","*/.env","wp-config.php","config.php","*/settings.py","application.properties","application.yml",
        "config/application.*","src/main/resources/application.*"]

def detect(path):
    kind = next((k for m, k in MARK if os.path.exists(os.path.join(path, m))), None)
    if kind in ("Node.js","PHP"):
        t = read(os.path.join(path, "package.json" if kind == "Node.js" else "composer.json"))
        names = [("codeigniter","CodeIgniter")] if kind == "PHP" else [('"next"',"Next.js"),('"nuxt"',"Nuxt"),('"@angular/core"',"Angular"),('"react"',"React"),('"vue"',"Vue")]
        kind = next((k for m, k in names if m in t), kind)
    if not kind and glob.glob(os.path.join(path, "*.csproj")) + glob.glob(os.path.join(path, "*.runtimeconfig.json")): kind = ".NET"
    return kind

def projects(extra=()):
    for x in extra:
        if os.path.isdir(x): yield x, detect(x) or "Added by hand"
    for base in ("/var/www","/srv","/opt","/home"):
        for path, dirs, files in os.walk(base):
            kind = None if path == base else detect(path)
            dirs[:] = [] if kind or path[len(base):].count("/") > 2 else [d for d in dirs if d[0] != "." and d not in ("node_modules","vendor","venv")]
            if kind and path not in extra: yield path, kind

def configs(p):
    return sorted({f for c in CONF for f in glob.glob(os.path.join(p, c)) if os.path.isfile(f) and not os.path.islink(f)})

def databases(p):
    found = set()
    for f in configs(p):
        t = read(f)
        env = dict(re.findall(r"^\s*([A-Z0-9_]+)\s*=\s*[\"']?([^\"'\s#]*)", t, re.M))
        for k, host in env.items():
            if k.endswith("_HOST") and re.match("(DB|REDIS|MONGO|MYSQL|POSTGRES)", k) and host:
                pre = k[:-5]
                port = env.get(pre + "_PORT") or {"REDIS":6379,"MONGO":27017,"POSTGRES":5432}.get(pre.split("_")[0],
                       5432 if env.get(pre + "_CONNECTION") == "pgsql" else 3306)
                found.add((host, str(port)))
        for m in re.finditer(r"(mysql|mariadb|postgres(?:ql)?|mongodb|redis)://(?:[^/\s\"']*@)?([\w.-]+)(?::(\d+))?", t):
            found.add((m[2], m[3] or {"m":"3306","p":"5432","r":"6379"}[m[1][0]] if m[1] != "mongodb" else m[3] or "27017"))
        m = re.search(r"DB_HOST['\"]\s*,\s*['\"]([\w.-]+)(?::(\d+))?", t)
        if m: found.add((m[1], m[2] or "3306"))
        for m in re.finditer(r"['\"]HOST['\"]\s*:\s*['\"]([\w.-]+)", t): found.add((m[1], "5432" if "postgres" in t else "3306"))
    out = []
    for h, port in sorted(found):
        try: socket.create_connection((h, int(port)), 2).close(); up = True
        except (OSError, ValueError): up = False
        out.append({"at": f"{h}:{port}", "up": up})
    return out

def uses(p, text): return re.search(re.escape(p) + r"(?![\w.-])", text) is not None

def services(p):
    out = []
    for f in glob.glob("/etc/systemd/system/*.service"):
        n = os.path.basename(f)
        if "@" not in n and uses(p, read(f)): out.append(["systemd", n, sh("systemctl","is-active",n)[1]])
    for f in glob.glob("/etc/supervisor/conf.d/*.conf"):
        for block in re.split(r"(?=^\[program:)", read(f), flags=re.M):
            m = re.match(r"\[program:([\w-]+)\]", block)
            if m and uses(p, block):
                for line in sh("supervisorctl","status")[1].splitlines():
                    w = line.split()
                    if len(w) > 1 and w[0].split(":")[0] == m[1]: out.append(["supervisor", w[0], w[1]])
    return out

def sites(p):
    return [f for f in glob.glob("/etc/nginx/sites-available/*")
            if re.search(r"^\s*(root|alias)\s+" + re.escape(p) + r"(/|;|\s)", read(f), re.M)]

def urls(p):
    out = []
    for f in sites(p):
        if not os.path.exists("/etc/nginx/sites-enabled/" + os.path.basename(f)): continue
        for block in re.split(r"\bserver\s*\{", re.sub(r"#.*", "", read(f)))[1:]:
            listen = re.findall(r"\blisten\s+(?:[\d.]+:|\[::\]:)?(\d+)([^;]*);", block)
            if not uses(p, block) or not listen: continue
            name = re.search(r"\bserver_name\s+([^\s;]+)", block)
            port, flags = next((x for x in listen if "ssl" in x[1]), listen[0])
            out.append([name[1] if name else "", int(port), "ssl" in flags or port == "443"])
    return out

def info(p, kind):
    on = [os.path.exists("/etc/nginx/sites-enabled/" + os.path.basename(s)) for s in sites(p)]
    down = os.path.exists(p + "/storage/framework/down") if kind == "Laravel" else bool(on) and not any(on)
    return {"path": p, "kind": kind, "down": down, "dbs": databases(p), "services": services(p),
            "sites": [os.path.basename(s) for s in sites(p)], "files": configs(p), "urls": urls(p)}

def artisan(p, cmd):
    return sh("sudo","-u","#%d" % os.stat(p).st_uid, "php", p + "/artisan", cmd)

def power(p, kind, up):
    log, svc = [], services(p)
    for k, n, _ in svc:
        tool = "systemctl" if k == "systemd" else "supervisorctl"
        log.append(f"{n}: {sh(tool, 'start' if up else 'stop', n)[0] == 0}")
    if kind == "Laravel": log.append(artisan(p, "up" if up else "down")[1])
    else:
        for s in sites(p):
            link = "/etc/nginx/sites-enabled/" + os.path.basename(s)
            if up and not os.path.exists(link): os.symlink(s, link); log.append("site enabled")
            elif not up and os.path.islink(link): os.remove(link); log.append("site disabled")
        if sites(p) and sh("nginx","-t")[0] == 0: sh("systemctl","reload","nginx")
    return " | ".join(log) or "Nothing found to stop or start for this app"

def lines(*a):
    try: c, o = sh(*a); return o.splitlines() if c == 0 else []
    except Exception: return []

def overview():
    units = {l.split()[0] for l in lines("systemctl","list-unit-files","--type=service","--no-legend")}
    custom = set(os.path.basename(f) for f in glob.glob("/etc/systemd/system/*.service"))
    keep = r"nginx|apache|php|mysql|mariadb|postgres|redis|mongo|docker|supervisor|^cron|queue|worker|pm2"
    services = [{"name": u[:-8], "state": sh("systemctl","is-active",u)[1]} for u in sorted(units)
                if "@" not in u and (u in custom or re.search(keep, u))]
    dbs = []
    for s in services:
        if s["name"] not in ("mysql","mariadb","postgresql","redis-server","mongod"): continue
        d = dict(s, databases=[], connections=[])
        if s["name"] in ("mysql","mariadb"):
            d["databases"] = lines("mysql","-N","-e","show databases")
            d["connections"] = lines("mysql","-N","-e","select concat(u,' from ',h,' on ',d,': ',c) from (select user u, substring_index(host,':',1) h, ifnull(db,'-') d, count(*) c from information_schema.processlist where id<>connection_id() and user not in ('system user','event_scheduler') group by u,h,d) x")
            d["databases"] = [n for n in d["databases"] if n not in ("mysql","sys","information_schema","performance_schema")]
        elif s["name"] == "postgresql":
            d["databases"] = lines("sudo","-u","postgres","psql","-Atc","select datname from pg_database where not datistemplate and datname<>'postgres'")
        dbs.append(d)
    cron = [{"name": n.removesuffix(".disabled"), "state": "disabled" if n.endswith(".disabled") else "enabled"}
            for n in sorted(os.listdir("/etc/cron.d")) if "." not in n.removesuffix(".disabled")]
    ports = sorted({int(l.split()[3].rsplit(":",1)[1]) for l in lines("ss","-tlnH")})
    return {"services": services, "dbservers": dbs, "cron": cron, "ports": ports}

def inside(p, f):
    r = os.path.realpath(f)
    assert r == os.path.realpath(p) or r.startswith(os.path.realpath(p) + "/"), "outside the project"
    return r

def main(a):
    if a["op"] == "scan": return {"apps": [info(p, k) for p, k in projects(a["extra"])], **overview()}
    p, kind = next(x for x in projects(a["extra"]) if x[0] == a["path"])   # only real projects
    if a["op"] == "power": return power(p, kind, a["up"])
    if a["op"] == "ls":
        d = inside(p, a["dir"])
        return sorted(([e.name, e.is_dir()] for e in os.scandir(d) if not e.is_symlink() and e.name not in (".git",)), key=lambda x: (not x[1], x[0]))[:500]
    f = inside(p, a["file"]); assert os.path.isfile(f) and os.path.getsize(f) <= 40000, "only text files up to 40 KB"
    old = read(f); assert "\0" not in old and "\ufffd" not in old, "not a text file"; digest = hashlib.sha256(old.encode()).hexdigest()
    if a["op"] == "read": return {"text": old, "hash": digest}
    assert digest == a["hash"], "File changed on the server. Open it again."
    os.makedirs("/var/backups/fleet", mode=0o700, exist_ok=True)   # outside the web root
    shutil.copy2(f, f"/var/backups/fleet/{int(time.time())}{f.replace('/', '_')}")
    with open(f, "w") as h: h.write(a["text"])
    if kind == "Laravel": artisan(p, "config:clear"); artisan(p, "queue:restart")
    for k, n, state in services(p):
        if state in ("active", "RUNNING"): sh("systemctl" if k == "systemd" else "supervisorctl", "restart", n)
    return "Saved, backup made, running services of this app restarted"

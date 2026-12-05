"""Build installable, reproducible ZIPs from committed theme and core files."""
from pathlib import Path
from subprocess import check_output
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import sys

repo = Path(__file__).resolve().parents[1]
output = Path(sys.argv[1]) if len(sys.argv)>1 else repo / "dist"
output.mkdir(parents=True,exist_ok=True)
for component in ("themes/qotbimeh","plugins/qotbimeh-core"):
    root = "wp-content/" + component
    files = check_output(["git","ls-tree","-rz","--name-only","HEAD",root],cwd=repo).decode().split("\0")
    archive = output / (component.split("/")[-1] + ".zip")
    with ZipFile(archive,"w") as bundle:
        for path in sorted(filter(None,files)):
            if path.endswith("/FixtureGateway.php"):
                continue
            info = ZipInfo(path.removeprefix("wp-content/"+component.split("/")[0]+"/"))
            info.create_system=3
            info.external_attr=0o100644 << 16
            data=check_output(["git","show","HEAD:"+path],cwd=repo)
            bundle.writestr(info,data,compress_type=ZIP_DEFLATED,compresslevel=9)
    with ZipFile(archive) as bundle:
        assert bundle.testzip() is None
    print(archive)

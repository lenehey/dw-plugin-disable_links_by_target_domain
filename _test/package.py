"""Create a deterministic installable ZIP from tracked files in the current commit."""
import pathlib, subprocess, sys, zipfile
root=pathlib.Path(__file__).resolve().parents[1]
out=pathlib.Path(sys.argv[1]).resolve()
files=subprocess.check_output(['git','ls-files','-z'],cwd=root).decode().split('\0')
with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as archive:
    for name in sorted(filter(None,files)):
        if name.startswith(('.github/','_test/')) or name=='.gitignore': continue
        info=zipfile.ZipInfo('disable_links_by_target_domain/'+name,date_time=(2026,12,14,0,0,0))
        info.external_attr=0o100644<<16
        archive.writestr(info,(root/name).read_bytes(),compress_type=zipfile.ZIP_DEFLATED)
print(out)

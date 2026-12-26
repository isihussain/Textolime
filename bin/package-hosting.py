"""Build only the ready-to-upload editor files; never package local configuration or private data."""
from pathlib import Path
import json, re, sys, zipfile
ROOT=Path(__file__).resolve().parents[1]
version=json.loads((ROOT/'cms/assets/project.json').read_text())['version']
if not re.fullmatch(r'\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\.\d+)?',version):
    raise SystemExit('Invalid release version')
if len(sys.argv)>1 and sys.argv[1]!='v'+version:
    raise SystemExit('Release tag differs from project version')
files=[
 ('cms/index.php','textolime/index.php'),('cms/.htaccess','textolime/.htaccess'),
 ('cms/lib/.htaccess','textolime/lib/.htaccess'),
 ('cms/lib/Store.php','textolime/lib/Store.php'),('cms/lib/Setup.php','textolime/lib/Setup.php'),
 ('cms/lib/Updates.php','textolime/lib/Updates.php'),
 *[(f'cms/assets/{f}',f'textolime/assets/{f}') for f in ['app.js','ui.css','brand.svg','fontawesome.css','fontawesome-LICENSE.txt','project.json']],
 ('LICENSE','textolime/LICENSE'),('NOTICE','textolime/NOTICE'),
 ('packaging/INSTALL-EN.txt','textolime/INSTALL-EN.txt'),('packaging/INSTALL-RU.txt','textolime/INSTALL-RU.txt')
]
dest=ROOT/f'Textolime-v{version}-Hosting.zip'
with zipfile.ZipFile(dest,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
    for source,target in files:
        src=ROOT/source
        if not src.is_file() or src.is_symlink():raise SystemExit('Missing or unsafe package file: '+source)
        info=zipfile.ZipInfo(target,(1980,1,1,0,0,0));info.external_attr=(0o100644)<<16;info.compress_type=zipfile.ZIP_DEFLATED
        z.writestr(info,src.read_bytes(),compresslevel=9)
with zipfile.ZipFile(dest) as z:
    assert z.testzip() is None and set(z.namelist())=={target for _,target in files}
print(dest.name)

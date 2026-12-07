# Notice

This project is a native PHP 8.5+ port of
[pyembroidery](https://github.com/EmbroidePy/pyembroidery) (MIT licensed),
pinned at upstream commit `c16d1b4`.

pyembroidery itself is based on Embroidermodder / libembroidery. Upstream
credits (from the pyembroidery README):

- The Embroidermodder Team
- Josh Varga
- Jonathan Greig (redteam316)
- fabriciocouto
- frno7
- Trever Adams
- Rudolfo (http://www.achatina.de/sewing/main/TECHNICL.HTM)
- wwderw
- Purple-bobby
- Jason Weiler

And the countless other people who put forward good works in figuring out
these formats, and those who may yet do so.

This software is in no way derived from or based on Jackson Yee's abandoned
2006 "pyembroidery" project. The name was taken from libEmbroidery by the
upstream author.

Generated data files in `src/` (NamedColors, EmbThreadJef/Pec/Sew/Shv/Hus,
PecGraphicsBlank, PngCharacters) are derived mechanically from upstream
source tables by `tools/generate_data.py`.

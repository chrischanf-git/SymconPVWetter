"""Compatibility entry point: use the current 3x-height/no-vertical-scroll tests.

The original v1.1.30 test asserted a full-height zoom; as of v1.1.33 the
user explicitly wants a 3x enlargement that fits a smartphone viewport.
"""
from pathlib import Path
import runpy
runpy.run_path(str(Path(__file__).with_name('test_zoom_layout_v133.py')), run_name='__main__')

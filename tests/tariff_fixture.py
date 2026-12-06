"""Small synthetic Office Open XML workbook for the disposable test site."""
from io import BytesIO
from zipfile import ZipFile, ZIP_DEFLATED
from xml.sax.saxutils import escape

def workbook(large=False):
    stream = BytesIO()
    rel = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    main = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    sheets = {"Guide": [["guide"], ["Synthetic test data"]], "Rules": [
        ["code", "label", "type", "value"], ["first", "پایه نمونه", "base", "1001"],
        ["factor", "ضریب نمونه", "factor_bp", "15000"]]}
    if large:
        sheets["Rules"] = [["units","cost"] + ["column"+str(i) for i in range(15)]] + [[f"[{i},{i+1})",str(i+1)]+["x"]*15 for i in range(800)]
    with ZipFile(stream, "w", ZIP_DEFLATED) as z:
        def relations(entries):
            return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' + "".join(
                f'<Relationship Id="r{i}" Type="{rel}/{kind}" Target="{path}"/>' for i,kind,path in entries) + '</Relationships>'
        z.writestr("_rels/.rels", relations([(1,"officeDocument","xl/workbook.xml")]))
        z.writestr("xl/_rels/workbook.xml.rels", relations([(i,"worksheet",f"worksheets/sheet{i}.xml") for i in range(1,3)]))
        z.writestr("[Content_Types].xml", '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'+''.join(f'<Override PartName="/xl/worksheets/sheet{i}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' for i in (1,2))+'</Types>')
        z.writestr("xl/workbook.xml", f'<workbook xmlns="{main}" xmlns:r="{rel}"><sheets>'+''.join(f'<sheet name="{name}" sheetId="{i}" r:id="r{i}"/>' for i,name in enumerate(sheets,1))+'</sheets></workbook>')
        for i,rows in enumerate(sheets.values(),1):
            xml = ''.join(f'<row r="{n}">'+''.join(f'<c r="{chr(65+j)}{n}" t="inlineStr"><is><t>{escape(v)}</t></is></c>' for j,v in enumerate(row))+'</row>' for n,row in enumerate(rows,1))
            z.writestr(f"xl/worksheets/sheet{i}.xml",f'<worksheet xmlns="{main}"><sheetData>{xml}</sheetData></worksheet>')
    return stream.getvalue()

if __name__ == "__main__":
    import sys
    sys.stdout.buffer.write(workbook("--large" in sys.argv))

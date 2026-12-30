"""api_trial.py — legacy Flask prototype (hardened)."""

import os
import re
import sqlite3
import xml.etree.ElementTree as ET

from flask import Flask, jsonify
from flask_cors import CORS
from flask_restplus import Api, Resource, reqparse
from indic_transliteration import sanscript

# Start Flask app.
app = Flask(__name__)
app.config["JSON_AS_ASCII"] = False
# Show request duration.
app.config.SWAGGER_UI_REQUEST_DURATION = True
CORS(app)
apiversion = "v0.0.1"
api = Api(
    app,
    version=apiversion,
    title="Cologne Sanskrit-lexicon API",
    description="Provides APIs to Cologne Sanskrit lexica.",
)

# List of 34 open domain cologne dictionaries.
cologne_dicts = [
    "acc", "ae", "ap90", "ben", "bhs", "bop", "bor", "bur", "cae", "ccs",
    "gra", "gst", "ieg", "inm", "krm", "mci", "md", "mw", "mw72", "mwe",
    "pe", "pgn", "pui", "pw", "pwg", "sch", "shs", "skd", "snp", "stc",
    "vcp", "vei", "wil", "yat",
]
ALLOWED_DICTS = frozenset(cologne_dicts)
MAX_RESULTS = 100
MAX_QUERY_LEN = 200
MAX_PATTERN_LEN = 80


def _validate_dict(dictionary):
    d = str(dictionary).lower()
    if d not in ALLOWED_DICTS:
        raise ValueError("Unsupported dictionary code")
    return d


def find_sqlite(dictionary):
    """Return path to the sqlite file based on cologne server or local."""
    d = _validate_dict(dictionary)
    path = os.path.abspath(__file__)
    if path.startswith("/nfs/"):
        intermediate = os.path.join(d.upper() + "Scan", "2020", "web", "sqlite", d + ".sqlite")
    else:
        intermediate = d
    return os.path.join("..", intermediate, "web", "sqlite", d + ".sqlite")


def convert_sanskrit(text, inTran, outTran):
    """Return transliterated adjusted text."""
    text1 = ""
    text = text.replace("<srs/>", "")
    for counter, part in enumerate(re.split("<s>([^<]*)</s>", text)):
        if counter % 2 == 0:
            text1 += part
        else:
            text1 += '<span class="s">' + sanscript.transliterate(part, "slp1", outTran) + "</span>"
    text1 = text1.replace('<div n="1"/>', 'emsp;<div n="1"></div>')
    text1 = text1.replace('<div n="2"/>', 'emsp;emsp;<div n="2"></div>')
    text1 = text1.replace('<div n="3"/>', 'emsp;emsp;emsp;<div n="3"></div>')
    text1 = text1.replace('<div n="4"/>', 'emsp;emsp;emsp;emsp;<div n="4"></div>')
    text1 = text1.replace('<div n="5"/>', 'emsp;emsp;emsp;emsp;emsp;<div n="5"></div>')
    text1 = re.sub('<div n="([^"]*)"/>', r'<div n="\g<1>"></div>', text1)
    text1 = text1.replace("<lb/>", "<br />")
    text1 = text1.replace("<b>--", "<br /><b>--")
    text1 = text1.replace('<span class="s">--', '<br /><span class="s">--')
    text1 = text1.replace("— ", "<br />— ")
    return text1


def block1(data, inTran="slp1", outTran="slp1"):
    """Return a dict from input data."""
    root = ET.fromstring(data)
    key1 = root.findall("./h/key1")[0].text
    key2 = root.findall("./h/key2")[0].text
    pc = root.findall("./tail/pc")[0].text
    lnum = root.findall("./tail/L")[0].text
    m = re.split("<body>(.*)</body>", data)
    text = m[1]
    text1 = convert_sanskrit(text, inTran, outTran)
    return {"key1": key1, "key2": key2, "pc": pc, "text": text, "modifiedtext": text1, "lnum": lnum}


def block2(dictlist, column, value, inTran="slp1", outTran="devanagari"):
    """Return a dict with dictcode as key and a list of block1 as value (parameterized)."""
    if column not in ("lnum", "key"):
        raise ValueError("Unsupported query column")
    final = {}
    for dictionary in dictlist:
        d = _validate_dict(dictionary)
        sqlitepath = find_sqlite(d)
        result = []
        with sqlite3.connect(sqlitepath) as con:
            query1 = f"SELECT * FROM {d} WHERE {column} = ? LIMIT ?"
            for _headword, _lnum, data in con.execute(query1, (value, MAX_RESULTS)):
                result.append(block1(data, inTran, outTran))
        final[d] = result
    return final


def _escape_like(text):
    return text.replace("\\", "\\\\").replace("%", "\\%").replace("_", "\\_")


def block3(dictlist, pattern, inTran="slp1", outTran="devanagari"):
    """Return bounded wildcard headword matches (SQLite LIKE, no arbitrary regex)."""
    raw = str(pattern)
    if len(raw) > MAX_PATTERN_LEN:
        raise ValueError("Pattern too long")
    # Convert safe literal substring / '*' / '?' wildcards without executing user regexes.
    like_pat = _escape_like(raw.replace(".*", "*").replace(".", "?"))
    like_pat = like_pat.replace("*", "%").replace("?", "_")
    if not like_pat.strip("%_"):
        raise ValueError("Pattern must contain at least one literal character")
    final = {}
    for dictionary in dictlist:
        d = _validate_dict(dictionary)
        sqlitepath = find_sqlite(d)
        result = []
        with sqlite3.connect(sqlitepath) as con:
            query1 = f"SELECT * FROM {d} WHERE key LIKE ? ESCAPE '\\' LIMIT ?"
            for _headword, _lnum, data in con.execute(query1, (like_pat, MAX_RESULTS)):
                result.append(block1(data, inTran, outTran))
        final[d] = result
    return final


@api.route("/" + apiversion + "/dicts/<string:dictionary>/lnum/<string:lnum>")
@api.doc(params={"dictionary": "Dictionary code.", "lnum": "L number."})
class DL(Resource):
    """Return result for given dictionary and lnum."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, dictionary, lnum):
        try:
            d = _validate_dict(dictionary)
            lnum_val = float(lnum)
        except ValueError:
            return jsonify({"error": "Invalid dictionary or lnum"}), 400
        return jsonify(block2([d], "lnum", lnum_val))


@api.route("/" + apiversion + "/dicts/<string:dictionary>/hw/<string:hw>")
@api.doc(params={"dictionary": "Dictionary code.", "hw": "Headword to search."})
class DH(Resource):
    """Return result for given dictionary and headword."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, dictionary, hw):
        try:
            d = _validate_dict(dictionary)
        except ValueError:
            return jsonify({"error": "Invalid dictionary"}), 400
        return jsonify(block2([d], "key", str(hw)[:MAX_QUERY_LEN]))


@api.route("/" + apiversion + "/dicts/<string:dictionary>/reg/<string:reg>")
@api.doc(params={"dictionary": "Dictionary code.", "reg": "Wildcard pattern (* and ?) to match headwords."})
class DR(Resource):
    """Return result for given dictionary and wildcard pattern."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, dictionary, reg):
        try:
            d = _validate_dict(dictionary)
            final = block3([d], reg)
        except ValueError:
            return jsonify({"error": "Invalid dictionary or pattern"}), 400
        return jsonify(final)


@api.route("/" + apiversion + "/hw/<string:hw>")
@api.doc(params={"hw": "Headword to search in all dictionaries."})
class H(Resource):
    """Return the entries of headword from all dictionaries."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, hw):
        return jsonify(block2(cologne_dicts, "key", str(hw)[:MAX_QUERY_LEN]))


@api.route("/" + apiversion + "/hw/<string:hw>/<string:inTran>/<string:outTran>")
@api.doc(params={"hw": "Headword to search.", "inTran": "Input transliteration.", "outTran": "Output transliteration."})
class HIO(Resource):
    """Return entries of this headword from all dictionaries."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, hw, inTran, outTran):
        return jsonify(block2(cologne_dicts, "key", str(hw)[:MAX_QUERY_LEN], inTran, outTran))


@api.route("/" + apiversion + "/reg/<string:reg>")
@api.doc(params={"reg": "Wildcard pattern (* and ?) to search in all dictionaries."})
class R(Resource):
    """Return entries matching wildcard pattern from all dictionaries."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, reg):
        try:
            final = block3(cologne_dicts, reg)
        except ValueError:
            return jsonify({"error": "Invalid pattern"}), 400
        return jsonify(final)


@api.route("/" + apiversion + "/dicts/<string:dictionary>/hw/<string:hw>/<string:inTran>/<string:outTran>")
@api.doc(params={"dictionary": "Dictionary code.", "hw": "Headword to search.", "inTran": "Input transliteration.", "outTran": "Output transliteration."})
class DHIO(Resource):
    """Return entries of this headword from specified dictionary."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, dictionary, hw, inTran, outTran):
        try:
            d = _validate_dict(dictionary)
        except ValueError:
            return jsonify({"error": "Invalid dictionary"}), 400
        hw_slp1 = sanscript.transliterate(str(hw)[:MAX_QUERY_LEN], inTran, "slp1")
        return jsonify(block2([d], "key", hw_slp1, inTran, outTran))


@api.route("/" + apiversion + "/reg/<string:reg>/<string:inTran>/<string:outTran>")
@api.doc(params={"reg": "Wildcard pattern (* and ?).", "inTran": "Input transliteration.", "outTran": "Output transliteration."})
class RIO(Resource):
    """Return entries matching wildcard pattern from all dictionaries."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, reg, inTran, outTran):
        reg_slp1 = sanscript.transliterate(str(reg)[:MAX_PATTERN_LEN], inTran, "slp1")
        try:
            final = block3(cologne_dicts, reg_slp1, inTran, outTran)
        except ValueError:
            return jsonify({"error": "Invalid pattern"}), 400
        return jsonify(final)


@api.route("/" + apiversion + "/dicts/<string:dictionary>/reg/<string:reg>/<string:inTran>/<string:outTran>")
@api.doc(params={"dictionary": "Dictionary code.", "reg": "Wildcard pattern (* and ?).", "inTran": "Input transliteration.", "outTran": "Output transliteration."})
class DRIO(Resource):
    """Return entries matching wildcard pattern from specified dictionary."""

    get_parser = reqparse.RequestParser()

    @api.expect(get_parser, validate=True)
    def get(self, dictionary, reg, inTran, outTran):
        reg_slp1 = sanscript.transliterate(str(reg)[:MAX_PATTERN_LEN], inTran, "slp1")
        try:
            d = _validate_dict(dictionary)
            final = block3([d], reg_slp1, inTran, outTran)
        except ValueError:
            return jsonify({"error": "Invalid dictionary or pattern"}), 400
        return jsonify(final)


if __name__ == "__main__":
    app.run(debug=os.environ.get("FLASK_DEBUG") == "1")

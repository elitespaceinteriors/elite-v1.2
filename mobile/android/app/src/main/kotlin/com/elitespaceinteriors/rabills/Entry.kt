package com.elitespaceinteriors.rabills

enum class Field(val label: String, val hint: String, val decimals: Int) {
    Location("Location", "", 0), Count("No.", "", 4), Length("Length", "m", 6), Width("Width", "m", 6), Height("Height", "m", 6);
}

/** Only the boxes the item's unit needs. */
fun fieldsFor(mode: String): List<Field> = when (mode) {
    "area", "volume" -> Field.entries
    "length" -> listOf(Field.Location, Field.Count, Field.Length)
    else -> listOf(Field.Location, Field.Count)
}

fun Line.value(field: Field) = when (field) {
    Field.Location -> location; Field.Count -> count; Field.Length -> length; Field.Width -> width; Field.Height -> height
}

fun Line.with(field: Field, value: String) = when (field) {
    Field.Location -> copy(location = value)
    Field.Count -> copy(count = value)
    Field.Length -> copy(length = value)
    // As on the website, typing a width or height hands the choice of area basis back to the filled dimension.
    Field.Width -> copy(width = value, basis = "auto")
    Field.Height -> copy(height = value, basis = "auto")
}

/** Number-pad typing. Keys: digits, ".", "-" (count only, for deductions) and "<" (backspace). */
fun typeKey(current: String, key: Char, field: Field, replace: Boolean): String {
    if (key == '-') return if (field != Field.Count) current else if (current.startsWith("-")) current.drop(1) else "-$current"
    if (key == '<') return if (replace) "" else current.dropLast(1)
    val start = if (replace) (if (current.startsWith("-")) "-" else "") else current
    if (key == '.') return if ('.' in start) start else if (start.isEmpty() || start == "-") "${start}0." else "$start."
    val next = if (start == "0" || start == "-0") start.dropLast(1) + key else start + key
    val whole = next.removePrefix("-").substringBefore('.')
    val fraction = next.substringAfter('.', "")
    return if (whole.length > (if (field == Field.Count) 6 else 5) || fraction.length > field.decimals) current else next
}

/** "2." and "-" are half-typed; send a clean number. */
fun Line.cleaned(): Line {
    fun tidy(value: String) = value.trim().removeSuffix(".").let { if (it == "-") "" else it }
    return copy(location = location.trim(), count = tidy(count).ifEmpty { "0" }, length = tidy(length), width = tidy(width), height = tidy(height))
}

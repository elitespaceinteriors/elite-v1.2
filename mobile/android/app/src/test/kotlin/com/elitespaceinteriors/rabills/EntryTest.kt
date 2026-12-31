package com.elitespaceinteriors.rabills

import org.junit.Assert.assertEquals
import org.junit.Test

class EntryTest {
    private fun type(keys: String, field: Field = Field.Length, start: String = "") = keys.foldIndexed(start) { i, value, key -> typeKey(value, key, field, replace = i == 0) }

    @Test fun typesNumbersAsAPersonExpects() {
        assertEquals("3.125", type("3.125"))
        assertEquals("0.5", type(".5"))
        assertEquals("5", type("05"))
        assertEquals("1.2", type("1.2."))
        assertEquals("1.23", type("1.234<"))
        assertEquals("7", type("7", start = "12")) // The first digit replaces what was there.
    }

    @Test fun minusIsForDeductionsInTheCountOnly() {
        assertEquals("-2", type("2-", Field.Count))
        assertEquals("2", type("2--", Field.Count))
        assertEquals("-5", typeKey("-1", '5', Field.Count, replace = true)) // Minus first, then the number.
        assertEquals("2", type("2-", Field.Width))
    }

    @Test fun staysWithinTheServerLimits() {
        assertEquals("99999", type("999999"))
        assertEquals("1.123456", type("1.1234567"))
        assertEquals("1.1234", type("1.12345", Field.Count))
    }

    @Test fun showsOnlyTheBoxesAUnitNeeds() {
        assertEquals(listOf(Field.Location, Field.Count), fieldsFor("count"))
        assertEquals(listOf(Field.Location, Field.Count, Field.Length), fieldsFor("length"))
        assertEquals(5, fieldsFor("area").size)
        assertEquals("auto", Line("a", basis = "width").with(Field.Height, "2").basis)
    }

    @Test fun halfTypedNumbersAreTidied() {
        val line = Line("a", location = " Lobby ", count = "-", length = "2.", height = "3").cleaned()
        assertEquals(listOf("Lobby", "0", "2", "", "3"), listOf(line.location, line.count, line.length, line.width, line.height))
    }
}

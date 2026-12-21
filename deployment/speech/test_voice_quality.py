import unittest
from unittest.mock import Mock
from voice_quality import RepairBudget, repair, tokens, edit_count

class VoiceQualityTest(unittest.TestCase):
    def setUp(self):
        self.text = 'La Núria té tres llibres.'
        self.a = b'\x01\x00' * 16000
        self.b = b'\x02\x00' * 16000
        self.c = b'\x03\x00' * 16000

    def test_selects_better_actual_audio_and_stops(self):
        synth = Mock(side_effect=[self.b, self.c])
        recognize = Mock(side_effect=['La Núria té llibres', 'La Núria té 3 llibres'])
        budget = RepairBudget.for_text(self.text, True)
        self.assertEqual(repair(self.text, self.a, 16000, synth, recognize, budget), self.b)
        synth.assert_called_once()
        self.assertEqual(budget.report()['repaired_segments'], 1)
        self.assertEqual(budget.report()['word_errors'], 0)

    def test_never_replaces_with_worse_or_tied_candidate(self):
        synth = Mock(side_effect=[self.b, self.c])
        recognize = Mock(side_effect=['La Núria té llibres', 'La Núria', 'La Núria té llibres'])
        budget = RepairBudget.for_text(self.text, True)
        self.assertIs(repair(self.text, self.a, 16000, synth, recognize, budget), self.a)
        self.assertEqual(synth.call_count, 2)
        self.assertEqual(budget.report()['word_errors'], 1)
        self.assertEqual(budget.remaining, 0)

    def test_unavailable_and_long_input_do_not_fake_success(self):
        synth = Mock()
        recognize = Mock(side_effect=RuntimeError('model missing'))
        budget = RepairBudget.for_text(self.text, True)
        self.assertIs(repair(self.text, self.a, 16000, synth, recognize, budget), self.a)
        self.assertEqual(budget.report()['status'], 'unavailable')
        self.assertEqual(budget.report()['checked_segments'], 0)
        synth.assert_not_called()
        recognize.reset_mock()
        budget = RepairBudget.for_text('x' * 361, True)
        self.assertIs(repair(self.text, self.a, 16000, synth, recognize, budget), self.a)
        recognize.assert_not_called()
        self.assertEqual(budget.report()['status'], 'not_checked')

    def test_silence_and_truncated_alternative_never_selected(self):
        synth = Mock(side_effect=[b'\x00\x00' * 16000, b'\x01\x00' * 100])
        recognize = Mock(return_value='La Núria té llibres')
        budget = RepairBudget.for_text(self.text, True)
        self.assertIs(repair(self.text, self.a, 16000, synth, recognize, budget), self.a)
        recognize.assert_called_once()

    def test_catalan_accents_elisions_and_numbers(self):
        self.assertEqual(edit_count(tokens('L’Ona té 2 llibres'), tokens("L'Ona té dos llibres")), 0)
        self.assertGreater(edit_count(tokens('sí'), tokens('si')), 0)

if __name__ == '__main__':
    unittest.main()

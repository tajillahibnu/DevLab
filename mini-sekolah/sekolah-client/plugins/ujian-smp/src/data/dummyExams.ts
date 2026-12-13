export type OptionKey = 'A' | 'B' | 'C' | 'D';

export interface DummyQuestion {
  id: number;
  order: number;
  topic: string;
  questionText: string;
  svgDiagram?: 'triangle' | 'coordinate' | 'stack';
  options: Record<OptionKey, string>;
  correctOption: OptionKey;
  explanation: string;
  points: number;
}

export interface DummyExamPackage {
  code: string;
  token: string;
  title: string;
  subject: string;
  classroom: string;
  teacher: string;
  durationMinutes: number;
  kkm: number;
  tone: 'blue' | 'lavender' | 'mint';
  notes: string;
  questions: DummyQuestion[];
}

export const DUMMY_EXAMS: DummyExamPackage[] = [
  {
    code: 'SMP-MTK-08',
    token: 'MTKSMP',
    title: 'Penilaian Akhir Semester — Matematika SMP',
    subject: 'Matematika',
    classroom: 'Kelas VIII-A',
    teacher: 'Budi Santoso, S.Pd., M.Pd.',
    durationMinutes: 45,
    kkm: 75,
    tone: 'blue',
    notes: 'Perhatikan gambar diagram pada soal geometri sebelum memilih jawaban.',
    questions: [
      {
        id: 101,
        order: 1,
        topic: 'Teorema Pythagoras',
        svgDiagram: 'triangle',
        questionText:
          'Perhatikan segitiga siku-siku ABC di bawah ini. Jika panjang sisi tegak AB = 6 cm dan sisi alas BC = 8 cm, berapakah panjang sisi miring AC?',
        options: {
          A: '9 cm',
          B: '10 cm',
          C: '12 cm',
          D: '14 cm',
        },
        correctOption: 'B',
        explanation: 'Menggunakan teorema Pythagoras: AC = √(6² + 8²) = √(36 + 64) = √100 = 10 cm.',
        points: 20,
      },
      {
        id: 102,
        order: 2,
        topic: 'Persamaan Linear',
        questionText: 'Jika diketahui persamaan linear 3x − 5 = 16, maka nilai dari 2x + 1 adalah ...',
        options: {
          A: '11',
          B: '13',
          C: '15',
          D: '17',
        },
        correctOption: 'C',
        explanation: '3x = 21 → x = 7, sehingga 2x + 1 = 2(7) + 1 = 15.',
        points: 20,
      },
      {
        id: 103,
        order: 3,
        topic: 'Fungsi & Grafik',
        svgDiagram: 'coordinate',
        questionText:
          'Perhatikan garis lurus pada bidang koordinat berikut yang melalui titik (0, 2) dan (2, 6). Gradien garis tersebut adalah ...',
        options: {
          A: '1',
          B: '2',
          C: '3',
          D: '4',
        },
        correctOption: 'B',
        explanation: 'Gradien m = (y2 − y1) / (x2 − x1) = (6 − 2) / (2 − 0) = 4 / 2 = 2.',
        points: 20,
      },
      {
        id: 104,
        order: 4,
        topic: 'Fungsi Kuadrat',
        questionText: 'Diketahui f(x) = x² − 4x + 7. Nilai minimum dari fungsi f(x) adalah ...',
        options: {
          A: '2',
          B: '3',
          C: '4',
          D: '7',
        },
        correctOption: 'B',
        explanation: 'Sumbu simetri x = -b/(2a) = 4/2 = 2. Nilai minimum f(2) = 4 − 8 + 7 = 3.',
        points: 20,
      },
      {
        id: 105,
        order: 5,
        topic: 'Akar & Eksponen',
        questionText: 'Hasil sederhana dari √144 + 2⁴ − 3² adalah ...',
        options: {
          A: '17',
          B: '19',
          C: '21',
          D: '25',
        },
        correctOption: 'B',
        explanation: '√144 = 12, 2⁴ = 16, 3² = 9. Maka 12 + 16 − 9 = 19.',
        points: 20,
      },
    ],
  },
  {
    code: 'SMP-INF-08',
    token: 'INFSMP',
    title: 'Evaluasi Harian — Informatika SMP',
    subject: 'Informatika',
    classroom: 'Kelas VIII-A',
    teacher: 'Budi Santoso, S.Pd., M.Pd.',
    durationMinutes: 30,
    kkm: 78,
    tone: 'lavender',
    notes: 'Soal menguji pemahaman algoritma dasar, jaringan komputer, dan basis data.',
    questions: [
      {
        id: 201,
        order: 1,
        topic: 'Struktur Data',
        svgDiagram: 'stack',
        questionText:
          'Perhatikan ilustrasi tumpukan data (Stack) di bawah ini. Jika dilakukan operasi Push(30), Push(40), lalu Pop(), elemen apakah yang berada di posisi paling atas (TOP)?',
        options: {
          A: '10',
          B: '20',
          C: '30',
          D: '40',
        },
        correctOption: 'C',
        explanation: 'Stack bersifat LIFO (Last In First Out). Setelah Push(30) dan Push(40), Pop() mengeluarkan 40 sehingga TOP adalah 30.',
        points: 25,
      },
      {
        id: 202,
        order: 2,
        topic: 'Sistem Bilangan',
        questionText: 'Representasi bilangan biner dari bilangan desimal 13 adalah ...',
        options: {
          A: '1011',
          B: '1100',
          C: '1101',
          D: '1110',
        },
        correctOption: 'C',
        explanation: '13 = 8 + 4 + 0 + 1 = 1101₂.',
        points: 25,
      },
      {
        id: 203,
        order: 3,
        topic: 'Jaringan & Keamanan',
        questionText: 'Protokol web yang mengenkripsi pertukaran data antara browser siswa dan server ujian menggunakan TLS adalah ...',
        options: {
          A: 'HTTP',
          B: 'FTP',
          C: 'HTTPS',
          D: 'SMTP',
        },
        correctOption: 'C',
        explanation: 'HTTPS menggunakan lapisan TLS/SSL untuk menjaga kerahasiaan dan integritas data.',
        points: 25,
      },
      {
        id: 204,
        order: 4,
        topic: 'Kompleksitas Algoritma',
        questionText: 'Kompleksitas waktu terbaik pada pencarian biner (Binary Search) untuk array yang sudah terurut dalam kasus rata-rata/terburuk adalah ...',
        options: {
          A: 'O(1)',
          B: 'O(log n)',
          C: 'O(n)',
          D: 'O(n²)',
        },
        correctOption: 'B',
        explanation: 'Binary search membagi ruang pencarian menjadi dua setiap langkah sehingga kompleksitasnya O(log n).',
        points: 25,
      },
    ],
  },
  {
    code: 'SMP-BIN-07',
    token: 'BINSMP',
    title: 'Try Out Literasi — Bahasa Indonesia SMP',
    subject: 'Bahasa Indonesia',
    classroom: 'Kelas VII-A & VIII-B',
    teacher: 'Siti Aminah, S.Pd.',
    durationMinutes: 30,
    kkm: 75,
    tone: 'mint',
    notes: 'Bacalah setiap kutipan teks dengan saksama sebelum menentukan jawaban.',
    questions: [
      {
        id: 301,
        order: 1,
        topic: 'Ide Pokok Paragraf',
        questionText:
          '“Penerapan perpustakaan digital sekolah mempermudah siswa mengakses referensi belajar kapan saja. Selain hemat kertas, sistem pencatatan peminjaman menjadi lebih cepat dan akurat.” Ide pokok kutipan tersebut adalah ...',
        options: {
          A: 'Penghematan penggunaan kertas di sekolah',
          B: 'Kemudahan dan manfaat perpustakaan digital sekolah',
          C: 'Cara mendaftar anggota perpustakaan baru',
          D: 'Kendala pencatatan peminjaman buku manual',
        },
        correctOption: 'B',
        explanation: 'Kalimat utama di awal paragraf membahas manfaat penerapan perpustakaan digital sekolah.',
        points: 25,
      },
      {
        id: 302,
        order: 2,
        topic: 'Ejaan Baku (EYD V)',
        questionText: 'Penulisan kata baku yang tepat sesuai EYD V terdapat pada kalimat ...',
        options: {
          A: 'Siswa diharap antri dengan tertib sebelum ujian dimulai.',
          B: 'Jadwal ujian praktek dilaksanakan minggu depan.',
          C: 'Kepala sekolah mengimbau peserta agar memeriksa kelengkapan alat tulis.',
          D: 'Analisa hasil belajar diumumkan secara daring.',
        },
        correctOption: 'C',
        explanation: 'Bentuk baku yang benar: mengimbau (bukan menghimbau), antre, praktik, analisis.',
        points: 25,
      },
      {
        id: 303,
        order: 3,
        topic: 'Kalimat Efektif',
        questionText: 'Manakah kalimat berikut yang paling efektif?',
        options: {
          A: 'Para siswa-siswi sekalian diharapkan masuk ke dalam ruangan.',
          B: 'Seluruh peserta ujian dimohon memasuki ruang ujian.',
          C: 'Agar supaya lulus, maka siswa harus rajin belajar.',
          D: 'Demi untuk ketertiban bersama, harap tenang.',
        },
        correctOption: 'B',
        explanation: 'Pilihan B tidak mengalami pleonasme (jamak ganda seperti para siswa-siswi atau konjungsi ganda agar supaya).',
        points: 25,
      },
      {
        id: 304,
        order: 4,
        topic: 'Majas',
        questionText: '“Angin pagi berbisik lembut menyambut langkah para pelajar menuju gerbang sekolah.” Kalimat tersebut mengandung majas ...',
        options: {
          A: 'Hiperbola',
          B: 'Personifikasi',
          C: 'Metafora',
          D: 'Ironi',
        },
        correctOption: 'B',
        explanation: 'Personifikasi memberi sifat manusia (“berbisik lembut”) kepada benda mati (“angin pagi”).',
        points: 25,
      },
    ],
  },
];

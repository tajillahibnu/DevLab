export type SdOptionKey = 'A' | 'B' | 'C' | 'D';
export type SdTfValue = 'Benar' | 'Salah';
export type SdQuestionType =
  | 'pilihan_ganda'
  | 'benar_salah_stimulus'
  | 'benar_salah'
  | 'jawaban_singkat'
  | 'uraian';

export interface SdStimulusItem {
  id: string;
  statement: string;
  correct: SdTfValue;
}

export interface SdQuestion {
  id: number;
  order: number;
  type: SdQuestionType;
  questionText: string;
  illustration?: 'apples' | 'clock' | 'shapes' | 'plant' | 'coins';
  // 1. Pilihan Ganda
  options?: Record<SdOptionKey, string>;
  correctOption?: SdOptionKey;
  // 2. Benar / Salah (tanpa stimulus)
  correctTf?: SdTfValue;
  // 3. Benar / Salah dengan Stimulus (cerita + beberapa pernyataan)
  stimulusTitle?: string;
  stimulusStory?: string;
  stimulusItems?: SdStimulusItem[];
  // 4. Jawaban Singkat
  acceptedAnswers?: string[];
  unitSuffix?: string;
  // 5. Uraian / Esai
  rubricGuide?: string;
  inputPlaceholder?: string;
  friendlyTip: string;
}

export type SdTimingMode = 'per_exam' | 'per_question' | 'both';

export interface SdExamPackage {
  code: string;
  token: string;
  subject: string;
  title: string;
  gradeLabel: string;
  timingMode: SdTimingMode;
  durationMinutes: number;
  questionSeconds?: number;
  tone: 'blue' | 'mint' | 'peach';
  questions: SdQuestion[];
}

export const DUMMY_SD_EXAMS: SdExamPackage[] = [
  {
    code: 'SD-MTK',
    token: 'MTKSD',
    subject: 'Matematika',
    title: 'Ujian Asyik Matematika SD / MI',
    gradeLabel: 'Kelas 3 - 5',
    timingMode: 'per_exam',
    durationMinutes: 30,
    tone: 'blue',
    questions: [
      {
        id: 1,
        order: 1,
        type: 'pilihan_ganda',
        illustration: 'apples',
        questionText:
          'Di keranjang kiri ada 4 apel merah. Di keranjang kanan ada 3 apel hijau. Berapa jumlah semua apel sekarang?',
        options: {
          A: '6 apel',
          B: '7 apel',
          C: '8 apel',
          D: '9 apel',
        },
        correctOption: 'B',
        friendlyTip: 'Hitung bersama ya: 4 apel + 3 apel = 7 apel!',
      },
      {
        id: 2,
        order: 2,
        type: 'benar_salah_stimulus',
        stimulusTitle: 'Cerita Kantin Sekolah Sehat',
        stimulusStory:
          'Saat jam istirahat, Lani pergi ke kantin sekolah. Lani membawa uang Rp10.000. Ia membeli 1 kotak susu seharga Rp4.000 dan 2 roti isi seharga Rp2.500 per buah. Lani sangat senang karena kantin selalu menjaga kebersihan.',
        questionText:
          'Berdasarkan cerita di atas, tentukan apakah tiap pernyataan berikut Benar atau Salah:',
        stimulusItems: [
          {
            id: 's1',
            statement: 'Total harga 2 roti isi yang dibeli Lani adalah Rp5.000.',
            correct: 'Benar',
          },
          {
            id: 's2',
            statement: 'Semua belanjaan Lani berjumlah Rp8.000.',
            correct: 'Salah',
          },
          {
            id: 's3',
            statement: 'Sisa uang kembalian Lani setelah membayar adalah Rp1.000.',
            correct: 'Benar',
          },
        ],
        friendlyTip: '2 roti = 2 × Rp2.500 = Rp5.000. Total belanja = Rp4.000 + Rp5.000 = Rp9.000. Kembalian = Rp1.000.',
      },
      {
        id: 3,
        order: 3,
        type: 'benar_salah',
        illustration: 'shapes',
        questionText:
          'Sebuah persegi memiliki sisi 5 cm. Benarkah keliling persegi tersebut adalah 20 cm?',
        correctTf: 'Benar',
        friendlyTip: 'Keliling persegi = 4 × 5 cm = 20 cm, jadi pernyataan tersebut Benar.',
      },
      {
        id: 4,
        order: 4,
        type: 'jawaban_singkat',
        illustration: 'coins',
        questionText:
          'Rani membawa uang Rp5.000 lalu membeli buku seharga Rp3.000. Berapa rupiah sisa uang Rani? (Tulis angkanya saja)',
        acceptedAnswers: ['2000', '2.000', 'rp2000', 'rp 2000', 'rp2.000'],
        unitSuffix: 'rupiah',
        inputPlaceholder: 'Contoh: 2000',
        friendlyTip: 'Rp5.000 - Rp3.000 = Rp2.000 (atau cukup tulis 2000).',
      },
      {
        id: 5,
        order: 5,
        type: 'uraian',
        questionText:
          'Edo memiliki 12 kelereng dan ingin membagikannya sama rata kepada 3 temannya. Jelaskan dengan bahasamu sendiri berapa kelereng yang didapat tiap teman dan bagaimana cara menghitungnya!',
        rubricGuide:
          'Contoh jawaban baik: Setiap teman mendapat 4 kelereng karena 12 dibagi 3 sama dengan 4 (atau 4 + 4 + 4 = 12).',
        inputPlaceholder: 'Tuliskan jawaban dan cara menghitungmu di sini...',
        friendlyTip: 'Untuk soal uraian, tuliskan angka hasil sekaligus alasan singkatnya ya!',
      },
      {
        id: 6,
        order: 6,
        type: 'pilihan_ganda',
        illustration: 'clock',
        questionText:
          'Lihat gambar jam! Jarum pendek menunjuk angka 9 dan jarum panjang menunjuk angka 12. Pukul berapakah sekarang?',
        options: {
          A: 'Pukul 07.00',
          B: 'Pukul 08.00',
          C: 'Pukul 09.00',
          D: 'Pukul 12.00',
        },
        correctOption: 'C',
        friendlyTip: 'Jarum pendek di angka 9 dan jarum panjang di 12 artinya pukul 09.00.',
      },
      {
        id: 7,
        order: 7,
        type: 'benar_salah',
        questionText: 'Hasil perkalian 6 × 4 sama dengan hasil penjumlahan 12 + 10.',
        correctTf: 'Salah',
        friendlyTip: '6 × 4 = 24, sedangkan 12 + 10 = 22. Jadi pernyataan ini Salah.',
      },
      {
        id: 8,
        order: 8,
        type: 'jawaban_singkat',
        questionText: 'Ada 18 permen dibagikan sama rata kepada 3 anak. Tiap anak menerima berapa permen?',
        acceptedAnswers: ['6', 'enam'],
        unitSuffix: 'permen',
        inputPlaceholder: 'Tulis angka jawaban...',
        friendlyTip: '18 ÷ 3 = 6 permen.',
      },
      {
        id: 9,
        order: 9,
        type: 'pilihan_ganda',
        questionText: 'Bangun datar yang memiliki 3 sisi dan 3 sudut disebut ...',
        options: { A: 'Persegi', B: 'Segitiga', C: 'Lingkaran', D: 'Persegi panjang' },
        correctOption: 'B',
        friendlyTip: 'Segitiga memiliki 3 sisi dan 3 titik sudut.',
      },
      {
        id: 10,
        order: 10,
        type: 'pilihan_ganda',
        questionText: 'Panjang pita Dina 1 meter. Dalam satuan sentimeter (cm), panjang pita tersebut adalah ...',
        options: { A: '10 cm', B: '50 cm', C: '100 cm', D: '1.000 cm' },
        correctOption: 'C',
        friendlyTip: '1 meter = 100 cm.',
      },
      {
        id: 11,
        order: 11,
        type: 'jawaban_singkat',
        questionText: 'Setengah dari 20 buah jeruk adalah ... buah.',
        acceptedAnswers: ['10', 'sepuluh'],
        unitSuffix: 'buah',
        inputPlaceholder: 'Tulis angkanya...',
        friendlyTip: '20 ÷ 2 = 10 buah jeruk.',
      },
      {
        id: 12,
        order: 12,
        type: 'benar_salah',
        questionText: 'Angka 7 pada bilangan 275 menempati nilai tempat puluhan.',
        correctTf: 'Benar',
        friendlyTip: '275 terdiri atas 2 ratusan, 7 puluhan, dan 5 satuan.',
      },
      {
        id: 13,
        order: 13,
        type: 'pilihan_ganda',
        questionText: 'Ibu membeli 2 kotak kue. Setiap kotak berisi 8 kue. Jumlah seluruh kue Ibu adalah ...',
        options: { A: '10 kue', B: '14 kue', C: '16 kue', D: '18 kue' },
        correctOption: 'C',
        friendlyTip: '2 × 8 = 16 kue.',
      },
      {
        id: 14,
        order: 14,
        type: 'pilihan_ganda',
        questionText: 'Sebuah persegi panjang memiliki panjang 6 cm dan lebar 4 cm. Luasnya adalah ...',
        options: { A: '10 cm²', B: '20 cm²', C: '24 cm²', D: '28 cm²' },
        correctOption: 'C',
        friendlyTip: 'Luas = panjang × lebar = 6 × 4 = 24 cm².',
      },
      {
        id: 15,
        order: 15,
        type: 'jawaban_singkat',
        questionText: 'Berapakah hasil penjumlahan 125 + 75?',
        acceptedAnswers: ['200', 'dua ratus'],
        inputPlaceholder: 'Tulis hasil penjumlahannya...',
        friendlyTip: '125 + 75 = 200.',
      },
    ],
  },
  {
    code: 'SD-BIN',
    token: 'BINSD',
    subject: 'Bahasa Indonesia',
    title: 'Membaca & Kalimat Baik SD / MI',
    gradeLabel: 'Kelas 2 - 4',
    timingMode: 'per_question',
    durationMinutes: 5,
    questionSeconds: 45,
    tone: 'mint',
    questions: [
      {
        id: 21,
        order: 1,
        type: 'benar_salah_stimulus',
        stimulusTitle: 'Kisah Taman Baca Kelas 3',
        stimulusStory:
          'Di sudut kelas 3B ada Taman Baca yang rapi. Setiap hari Jumat pagi, Bima dan teman-temannya bergantian merapikan buku cerita. Mereka membaca dengan tenang dan mengembalikan buku ke rak sesuai warna labelnya.',
        questionText: 'Tentukan Benar atau Salah untuk pernyataan tentang Taman Baca di atas:',
        stimulusItems: [
          {
            id: 'b1',
            statement: 'Bima merapikan buku cerita setiap hari Minggu pagi.',
            correct: 'Salah',
          },
          {
            id: 'b2',
            statement: 'Anak-anak mengembalikan buku ke rak sesuai warna labelnya.',
            correct: 'Benar',
          },
        ],
        friendlyTip: 'Pada cerita tertulis kegiatan merapikan dilakukan setiap hari Jumat pagi, bukan Minggu.',
      },
      {
        id: 22,
        order: 2,
        type: 'pilihan_ganda',
        questionText:
          '“Setiap pagi sebelum masuk kelas, Edo selalu menyapa Bapak dan Ibu Guru dengan ramah.” Sikap Edo menunjukkan anak yang ...',
        options: {
          A: 'Sopan santun',
          B: 'Pemalas',
          C: 'Ceroboh',
          D: 'Pemarah',
        },
        correctOption: 'A',
        friendlyTip: 'Menyapa guru dengan ramah adalah contoh sikap sopan santun.',
      },
      {
        id: 23,
        order: 3,
        type: 'jawaban_singkat',
        questionText: 'Lawan kata (antonim) dari kata “RAJIN” adalah ...',
        acceptedAnswers: ['malas'],
        inputPlaceholder: 'Ketik 1 kata jawaban...',
        friendlyTip: 'Lawan kata rajin adalah malas.',
      },
      {
        id: 24,
        order: 4,
        type: 'benar_salah',
        questionText: 'Kata tanya “Di mana” digunakan untuk menanyakan nama orang.',
        correctTf: 'Salah',
        friendlyTip: 'Kata tanya “Di mana” digunakan untuk menanyakan tempat, sedangkan “Siapa” untuk orang.',
      },
      {
        id: 25,
        order: 5,
        type: 'uraian',
        questionText:
          'Tuliskan satu kalimat ucapan yang baik ketika kamu tidak sengaja menjatuhkan pensil milik temanmu!',
        rubricGuide: 'Contoh jawaban baik: Maaf ya, aku tidak sengaja menjatuhkan pensilmu. Ini aku ambilkan.',
        inputPlaceholder: 'Tulis kalimatmu di sini...',
        friendlyTip: 'Selalu sertakan kata “maaf” dengan bahasa yang lembut dan sopan.',
      },
    ],
  },
  {
    code: 'SD-IPA',
    token: 'IPASD',
    subject: 'IPAS / Sains',
    title: 'Mengenal Alam & Tumbuhan SD / MI',
    gradeLabel: 'Kelas 4 - 6',
    timingMode: 'both',
    durationMinutes: 20,
    questionSeconds: 60,
    tone: 'peach',
    questions: [
      {
        id: 31,
        order: 1,
        type: 'pilihan_ganda',
        illustration: 'plant',
        questionText:
          'Perhatikan gambar tumbuhan di atas! Bagian tumbuhan yang berada di dalam tanah dan berfungsi menyerap air adalah ...',
        options: {
          A: 'Daun',
          B: 'Bunga',
          C: 'Akar',
          D: 'Buah',
        },
        correctOption: 'C',
        friendlyTip: 'Akar tumbuh di dalam tanah untuk menyerap air dan zat hara.',
      },
      {
        id: 32,
        order: 2,
        type: 'benar_salah_stimulus',
        stimulusTitle: 'Mengamati Cuaca Pagi Ini',
        stimulusStory:
          'Pagi hari matahari bersinar cerah. Menjelang siang, awan hitam mulai berkumpul di langit dan angin bertiup cukup kencang. Ibu segera mengangkat jemuran pakaian agar tidak kehujanan.',
        questionText: 'Berdasarkan pengamatan cuaca tersebut, pilih Benar atau Salah:',
        stimulusItems: [
          {
            id: 'i1',
            statement: 'Awan hitam dan angin kencang menandakan cuaca berpotensi hujan.',
            correct: 'Benar',
          },
          {
            id: 'i2',
            statement: 'Ibu menjemur pakaian baru ketika langit sudah gelap oleh awan mendung.',
            correct: 'Salah',
          },
        ],
        friendlyTip: 'Awan mendung gelap menandakan hujan akan turun sehingga pakaian dijemuran perlu segera diangkat.',
      },
      {
        id: 33,
        order: 3,
        type: 'benar_salah',
        questionText: 'Ayam, bebek, dan burung berkembang biak dengan cara bertelur.',
        correctTf: 'Benar',
        friendlyTip: 'Bangsa unggas/burung memang berkembang biak dengan cara bertelur (ovipar).',
      },
      {
        id: 34,
        order: 4,
        type: 'jawaban_singkat',
        questionText: 'Sumber energi panas dan cahaya terbesar bagi bumi adalah ...',
        acceptedAnswers: ['matahari', 'sinar matahari'],
        inputPlaceholder: 'Ketik jawabannya...',
        friendlyTip: 'Matahari memancarkan energi panas dan cahaya utama untuk kehidupan di bumi.',
      },
      {
        id: 35,
        order: 5,
        type: 'uraian',
        questionText:
          'Mengapa kita perlu membuang sampah plastik ke tempat sampah khusus, bukan ke selokan sekolah? Jelaskan singkat!',
        rubricGuide:
          'Contoh jawaban baik: Karena plastik sulit terurai dan bisa menyumbat selokan sehingga menyebabkan banjir atau lingkungan kotor.',
        inputPlaceholder: 'Tulis penjelasan singkatmu...',
        friendlyTip: 'Menjaga selokan tetap bersih mencegah banjir dan sarang nyamuk di sekolah.',
      },
    ],
  },
];

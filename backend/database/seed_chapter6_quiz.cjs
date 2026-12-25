/**
 * Idempotent Migration & Seeder for "Chapter 6 – Creating an App"
 * Applies additive quiz schema columns (if missing) and inserts the verified
 * 30-question Computer Science quiz grounded strictly in Chapter 6 (pp. 71–84).
 * Prevents duplicate quiz entries on repeated runs.
 */

const fs = require('fs');
const path = require('path');
const https = require('https');

const envPath = path.join(__dirname, '../.env');
const env = {};
if (fs.existsSync(envPath)) {
  fs.readFileSync(envPath, 'utf8').split('\n').forEach((line) => {
    if (line.trim() && !line.startsWith('#')) {
      const idx = line.indexOf('=');
      if (idx !== -1) {
        env[line.slice(0, idx).trim()] = line.slice(idx + 1).trim();
      }
    }
  });
}

const dbUrl = process.env.TURSO_DB_URL || process.env.CLASSFLOW_TURSO_DB_URL || env.TURSO_DB_URL;
const dbToken = process.env.TURSO_AUTH_TOKEN || process.env.CLASSFLOW_TURSO_AUTH_TOKEN || env.TURSO_AUTH_TOKEN;

if (!dbUrl || !dbToken) {
  console.error('Missing TURSO_DB_URL or TURSO_AUTH_TOKEN');
  process.exit(1);
}

const pipelineUrl = new URL(dbUrl.replace('libsql://', 'https://') + '/v2/pipeline');

function executeTurso(statements) {
  const requests = statements.map((stmt) => ({
    type: 'execute',
    stmt: typeof stmt === 'string' ? { sql: stmt } : stmt,
  }));
  requests.push({ type: 'close' });

  return new Promise((resolve, reject) => {
    const req = https.request(
      pipelineUrl,
      {
        method: 'POST',
        headers: {
          Authorization: `Bearer ${dbToken}`,
          'Content-Type': 'application/json',
        },
      },
      (res) => {
        let data = '';
        res.on('data', (chunk) => (data += chunk));
        res.on('end', () => {
          try {
            const parsed = JSON.parse(data);
            if (res.statusCode !== 200) {
              return reject(new Error(`HTTP ${res.statusCode}: ${data}`));
            }
            resolve(parsed.results || []);
          } catch (err) {
            reject(err);
          }
        });
      }
    );
    req.on('error', reject);
    req.write(JSON.stringify({ requests }));
    req.end();
  });
}

function argText(v) {
  return v === null || v === undefined ? { type: 'null', value: null } : { type: 'text', value: String(v) };
}
function argInt(v) {
  return v === null || v === undefined ? { type: 'null', value: null } : { type: 'integer', value: String(Math.trunc(v)) };
}
function argFloat(v) {
  return v === null || v === undefined ? { type: 'null', value: null } : { type: 'float', value: Number(v) };
}

const CHAPTER_6_QUESTIONS = [
  // ---- 15 Multiple-Choice Questions (10 Easy, 5 Moderate) ----
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'App Development Stages',
    question_text: 'Which of the following shows the correct order of the four key stages in the app development cycle?',
    options: [
      'Define → Design → Code → Test',
      'Design → Define → Test → Code',
      'Code → Design → Define → Test',
      'Define → Code → Design → Test',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Chapter 6 (p. 72) presents the four key stages in order: 1. Define, 2. Design, 3. Code, and 4. Test.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'Defining Purpose',
    question_text: 'In the first stage of app development (Define), what is your main focus?',
    options: [
      'Deciding what the app will do and the problem it solves',
      'Writing event code blocks in the Workspace',
      'Uploading background images in Choose Assets',
      'Testing buttons after the app is finished',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'In the Define step (p. 72), you identify the purpose of the app, who will use it, and what problem or learning experience it solves.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'Designing with App Lab',
    question_text: 'Which platform and tool are used in Chapter 6 to build the History Flashcards and Welcome to the Zoo apps?',
    options: [
      'Code.org App Lab',
      'MIT App Inventor',
      'Scratch Offline Editor',
      'Microsoft MakeCode',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Pages 72–73 instruct you to log in to Code.org, click New Project, and select App Lab.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'UI & Wireframes',
    question_text: 'What is a wireframe in app design?',
    options: [
      "A rough sketch of the app's screens to organise elements visually",
      'A code block used to play sound effects',
      'A list of element IDs stored in the Data tab',
      'A tool that deletes bugs from JavaScript code',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Page 73 explains that creating a wireframe—a rough sketch of your app’s screens—helps organise buttons, text, and images visually.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'Designing with App Lab',
    question_text: 'Which tab in Code.org App Lab lets you drag buttons, labels, and images onto a screen and edit their visual properties?',
    options: ['Design', 'Code', 'Data', 'Version History'],
    correct_answer: '0',
    marks: 1,
    explanation: 'Figures 6.1 and 6.5 (pp. 73, 75) show that the Design tab opens the Design Toolbox and PROPERTIES panel for arranging UI elements.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'UI Elements & Properties',
    question_text: 'In the Choose Assets dialog box (Figure 6.3), which two options let you add an image to a screen or Image element?',
    options: [
      'My Files and Link to Image',
      'Import Screen and Make Default',
      'Rename and Remix',
      'Workspace and Debug Console',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Page 74 and Figure 6.3 show My Files (upload from your computer) and Link to Image (paste an online image link) inside Choose Assets.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'UI Elements & Properties',
    question_text: 'Which UI element from the Design Toolbox is dragged onto Screen1_Back in Figure 6.6 to display the historical facts of a flashcard?',
    options: ['Text Area', 'Checkbox', 'Slider', 'Radio Button'],
    correct_answer: '0',
    marks: 1,
    explanation: 'Page 76 and Figure 6.6 instruct dragging a Text Area element (id: text_area) onto the back screen to show the historical details.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'UI Control Blocks',
    question_text: 'Which UI control block runs code when a specific user action (such as clicking a button) occurs on an element?',
    options: ['onEvent()', 'setScreen()', 'setText()', 'getText()'],
    correct_answer: '0',
    marks: 1,
    explanation: 'The UI Control Blocks table (p. 78) explains that onEvent("id", "click", function() { ... }) executes when the specified event occurs on that ID.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'UI Control Blocks',
    question_text: 'What is the purpose of the setText(id, text) block in App Lab?',
    options: [
      'It sets the text for the UI element with the specified ID',
      'It checks whether a checkbox is ticked',
      'It switches the active screen to another screen ID',
      'It creates a new screen in Design mode',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Page 78 defines setText(id, text) as: "It sets the text for the specified ID."',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Easy',
    topic: 'Testing & Debugging',
    question_text: 'What is the purpose of the Run button in Code.org App Lab?',
    options: [
      'To test how the app works',
      'To save and rename the project',
      'To close the App Lab window',
      'To add a new image asset',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Pages 80 and 82 state that clicking the Run button lets you test your app as a user to verify interactions and find bugs.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Moderate',
    topic: 'UI Elements & Properties',
    question_text: 'In Figure 6.2 (Start_button properties), which property gives the Flashcards button rounded corners (set to 49)?',
    options: [
      'border radius (px)',
      'border width (px)',
      'text alignment',
      'y position (px)',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Figure 6.2 (p. 74) shows border radius (px) set to 49, rounding the corners of the button.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Moderate',
    topic: 'Unique Element IDs',
    question_text: 'Why should you carefully update your code whenever you rename an element ID or screen ID in Design mode?',
    options: [
      'Otherwise the code will no longer be able to find that element and the app may not work as expected',
      'Renaming an ID automatically deletes the element from the screen',
      'Changing an ID resets the background color to white',
      'IDs are only displayed to end users on buttons',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'The Note on page 76 explains that code refers to each element by its unique ID; if the ID changes without updating code, the code cannot locate that element.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Moderate',
    topic: 'UI Control Blocks',
    question_text: 'Which two UI control blocks from page 78 retrieve (1) text from an element and (2) the state of a checkbox or radio button?',
    options: [
      'getText(id) and getChecked(id)',
      'setText(id, text) and setProperty()',
      'setScreen() and onEvent()',
      'getText(id) and setScreen()',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Page 78 lists getText(id) to get text from a specified ID and getChecked(id) to get the state of a checkbox or radio button.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Moderate',
    topic: 'History Flashcards App',
    question_text: 'In the History Flashcards app (Figure 6.9), what happens when the user clicks "image1" on Screen1_Front?',
    options: [
      'setScreen("Screen1_Back") runs to show the Battle of Plassey (1757) details',
      'setScreen("Home_Screen") returns the user to the start screen',
      'setScreen("Screen2_Front") skips directly to the second flashcard',
      'playSound() plays an animal audio clip',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Figure 6.9 (p. 79) shows onEvent("image1", "click", function() { setScreen("Screen1_Back"); }); which opens the Battle of Plassey back screen.',
  },
  {
    question_type: 'multiple_choice',
    difficulty: 'Moderate',
    topic: 'Welcome to the Zoo App',
    question_text: 'In the Welcome to the Zoo app (p. 84), which blocks execute when the "Play_Sound" and "Home" buttons are clicked?',
    options: [
      'playSound(...) for Play_Sound and setScreen("screen1") for Home',
      'setScreen("screen2") for Play_Sound and playSound(...) for Home',
      'setText() for Play_Sound and setProperty() for Home',
      'getChecked() for Play_Sound and setScreen("screen3") for Home',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'The Workspace code on page 84 wires Play_Sound to playSound("sound://category_animals/kitten.mp3") and Home to setScreen("screen1").',
  },

  // ---- 5 True or False Questions (4 Easy, 1 Moderate) ----
  {
    question_type: 'true_false',
    difficulty: 'Easy',
    topic: 'Designing with App Lab',
    question_text: 'Dragging and dropping UI elements in Code.org App Lab is part of the coding step.',
    options: ['True', 'False'],
    correct_answer: '1',
    marks: 1,
    explanation: 'False. Dragging and dropping UI elements onto screens takes place in the Design tab during the Design stage (pp. 73, 82).',
  },
  {
    question_type: 'true_false',
    difficulty: 'Easy',
    topic: 'Testing & Debugging',
    question_text: 'Testing an app ensures it works as intended for the user and helps identify bugs.',
    options: ['True', 'False'],
    correct_answer: '0',
    marks: 1,
    explanation: 'True. Pages 80–82 explain that testing finds errors and verifies every screen and button works as expected.',
  },
  {
    question_type: 'true_false',
    difficulty: 'Easy',
    topic: 'UI Control Blocks',
    question_text: 'Buttons and images in App Lab cannot have any click actions associated with them.',
    options: ['True', 'False'],
    correct_answer: '1',
    marks: 1,
    explanation: 'False. Both buttons and images (such as image1 in History Flashcards) can respond to click events using onEvent() (pp. 79, 82).',
  },
  {
    question_type: 'true_false',
    difficulty: 'Easy',
    topic: 'UI & Wireframes',
    question_text: 'Designing an app only involves writing code without thinking about screen layout.',
    options: ['True', 'False'],
    correct_answer: '1',
    marks: 1,
    explanation: 'False. Designing involves planning the UI, wireframes, screens, and layout of buttons, images, and text (pp. 73, 82).',
  },
  {
    question_type: 'true_false',
    difficulty: 'Moderate',
    topic: 'UI Control Blocks',
    question_text: 'In App Lab, lines starting with "//" are comments used to explain what the code does without affecting execution.',
    options: ['True', 'False'],
    correct_answer: '0',
    marks: 1,
    explanation: 'True. Figure 6.7 (p. 78) notes that comments written after // explain the code to make it easier to understand.',
  },

  // ---- 4 Fill in the Blanks Questions (3 Easy, 1 Moderate) ----
  {
    question_type: 'fill_in_blank',
    difficulty: 'Easy',
    topic: 'Defining Purpose',
    question_text: 'In app development, the __________ step involves deciding what the app should do and how it will work.',
    options: [],
    correct_answer: 'Define',
    accepted_answers: ['Define', 'define'],
    marks: 1,
    explanation: 'In the Define step (pp. 72, 82), you determine the app’s purpose, target users, and intended features.',
  },
  {
    question_type: 'fill_in_blank',
    difficulty: 'Easy',
    topic: 'UI & Wireframes',
    question_text: 'The __________ step is where you arrange buttons, images, and other elements on the screen.',
    options: [],
    correct_answer: 'Design',
    accepted_answers: ['Design', 'design'],
    marks: 1,
    explanation: 'The Design step (pp. 73, 82) focuses on planning the UI and arranging elements visually on screens.',
  },
  {
    question_type: 'fill_in_blank',
    difficulty: 'Easy',
    topic: 'Testing & Debugging',
    question_text: 'The __________ step helps find and fix errors in the app before it is shared.',
    options: [],
    correct_answer: 'Test',
    accepted_answers: ['Test', 'test', 'Testing', 'testing'],
    marks: 1,
    explanation: 'The Test step (pp. 80, 82) checks the running app for bugs and fixes errors before sharing.',
  },
  {
    question_type: 'fill_in_blank',
    difficulty: 'Moderate',
    topic: 'UI Control Blocks',
    question_text: 'The __________ block in App Lab is used to trigger a function when a specific action occurs, such as a button click or key press.',
    options: [],
    correct_answer: 'onEvent',
    accepted_answers: ['onEvent', 'onEvent()', 'onevent', 'onevent()'],
    marks: 1,
    explanation: 'Page 80 (Level-Up Challenge) and page 78 identify the onEvent block as the event handler for clicks and key presses.',
  },

  // ---- 3 Assertion and Reasoning Questions (1 Easy, 2 Moderate) ----
  {
    question_type: 'assertion_reasoning',
    difficulty: 'Easy',
    topic: 'Testing & Debugging',
    question_text:
      'Assertion (A): The Run button in Code.org is used to test how your app works.\nReasoning (R): The Run button deletes the current app and starts a new one.',
    options: [
      'Both A and R are true, and R explains A.',
      'Both A and R are true, but R does not explain A.',
      'A is true, but R is false.',
      'A is false, but R is true.',
    ],
    correct_answer: '2',
    marks: 1,
    explanation: 'A is true because clicking Run tests your app; R is false because Run executes the current project rather than deleting it (pp. 80, 83).',
  },
  {
    question_type: 'assertion_reasoning',
    difficulty: 'Moderate',
    topic: 'Designing with App Lab',
    question_text:
      'Assertion (A): The Design tab in App Lab helps you create the visual layout of the app.\nReasoning (R): In the Design tab, you can drag elements like buttons, images, and text onto the screen.',
    options: [
      'Both A and R are true, and R explains A.',
      'Both A and R are true, but R does not explain A.',
      'A is true, but R is false.',
      'A is false, but R is true.',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Both statements are true, and dragging UI elements in the Design tab directly creates the app’s visual layout (pp. 73, 83).',
  },
  {
    question_type: 'assertion_reasoning',
    difficulty: 'Moderate',
    topic: 'UI Control Blocks',
    question_text:
      'Assertion (A): The onEvent() block helps you make your app interactive.\nReasoning (R): The onEvent() block is used to play music in the background of the app.',
    options: [
      'Both A and R are true, and R explains A.',
      'Both A and R are true, but R does not explain A.',
      'A is true, but R is false.',
      'A is false, but R is true.',
    ],
    correct_answer: '2',
    marks: 1,
    explanation: 'A is true because onEvent() responds to user actions; R is false because playSound() is used to play audio (pp. 78, 83, 84).',
  },

  // ---- 3 Competency-Based Questions (3 Moderate) ----
  {
    question_type: 'competency_based',
    difficulty: 'Moderate',
    topic: 'Testing & Debugging',
    question_text: 'Arjun wants to check if the code of his app is working in Code.org App Lab. Which button should he click?',
    options: ['Run', 'Rename', 'Share', 'Remix'],
    correct_answer: '0',
    marks: 1,
    explanation: 'Clicking Run starts the app in preview mode so Arjun can verify every button, image click, and screen transition (pp. 80, 82).',
  },
  {
    question_type: 'competency_based',
    difficulty: 'Moderate',
    topic: 'UI Elements & Properties',
    question_text: 'Mishi wants a button in her app to display the word "Start". Which property in the Properties tab under Design mode should she edit?',
    options: ['text', 'id', 'text alignment', 'border radius (px)'],
    correct_answer: '0',
    marks: 1,
    explanation: 'As shown in Figure 6.2 (p. 74) and D.2 (p. 82), the text property controls the label shown on the button, whereas id is the unique identifier for code.',
  },
  {
    question_type: 'competency_based',
    difficulty: 'Moderate',
    topic: 'Welcome to the Zoo App',
    question_text:
      'In the Welcome to the Zoo app (p. 84), Riya renames "screen2" to "Monkey_Screen" in Design mode, and clicking the "Monkey" button stops opening the monkey screen. What should she change to fix this?',
    options: [
      'Update setScreen("screen2") inside onEvent("Monkey", "click", ...) to setScreen("Monkey_Screen")',
      'Change the button text property to "Monkey_Screen" in Design mode',
      'Replace setScreen("screen2") with setText("Monkey", "Monkey_Screen")',
      'Remove the Home button from screen1',
    ],
    correct_answer: '0',
    marks: 1,
    explanation: 'Per the Note on page 76 and Zoo code on page 84, when a screen ID is renamed, setScreen() in the event handler must be updated to the new ID ("Monkey_Screen").',
  },
];

async function run() {
  // 1. Validate question counts & difficulty ratios strictly before touching DB
  const total = CHAPTER_6_QUESTIONS.length;
  const easyCount = CHAPTER_6_QUESTIONS.filter((q) => q.difficulty === 'Easy').length;
  const modCount = CHAPTER_6_QUESTIONS.filter((q) => q.difficulty === 'Moderate').length;
  const totalMarks = CHAPTER_6_QUESTIONS.reduce((s, q) => s + q.marks, 0);
  if (total !== 30 || totalMarks !== 30 || easyCount !== 18 || modCount !== 12) {
    throw new Error(`Invalid counts: total=${total}, marks=${totalMarks}, easy=${easyCount}, moderate=${modCount}`);
  }

  // 2. Ensure additive columns exist safely
  const tablesToCheck = [
    {
      table: 'quizzes',
      columns: {
        subject: "ALTER TABLE quizzes ADD COLUMN subject VARCHAR(150) DEFAULT 'General'",
        difficulty: "ALTER TABLE quizzes ADD COLUMN difficulty VARCHAR(100) DEFAULT 'Mixed'",
        negative_marking: 'ALTER TABLE quizzes ADD COLUMN negative_marking REAL DEFAULT 0',
        easy_percentage: 'ALTER TABLE quizzes ADD COLUMN easy_percentage INTEGER DEFAULT 50',
        moderate_percentage: 'ALTER TABLE quizzes ADD COLUMN moderate_percentage INTEGER DEFAULT 50',
        randomize_questions: 'ALTER TABLE quizzes ADD COLUMN randomize_questions BOOLEAN DEFAULT 0',
        randomize_options: 'ALTER TABLE quizzes ADD COLUMN randomize_options BOOLEAN DEFAULT 0',
        require_guidelines: 'ALTER TABLE quizzes ADD COLUMN require_guidelines BOOLEAN DEFAULT 1',
        instructions_json: 'ALTER TABLE quizzes ADD COLUMN instructions_json TEXT DEFAULT NULL',
      },
    },
    {
      table: 'quiz_questions',
      columns: {
        topic: "ALTER TABLE quiz_questions ADD COLUMN topic VARCHAR(150) DEFAULT 'General'",
        difficulty: "ALTER TABLE quiz_questions ADD COLUMN difficulty VARCHAR(30) DEFAULT 'Easy'",
        explanation: "ALTER TABLE quiz_questions ADD COLUMN explanation TEXT DEFAULT ''",
        accepted_answers_json: 'ALTER TABLE quiz_questions ADD COLUMN accepted_answers_json TEXT DEFAULT NULL',
      },
    },
    {
      table: 'quiz_attempts',
      columns: {
        question_order_json: 'ALTER TABLE quiz_attempts ADD COLUMN question_order_json TEXT DEFAULT NULL',
        draft_answers_json: 'ALTER TABLE quiz_attempts ADD COLUMN draft_answers_json TEXT DEFAULT NULL',
        topic_breakdown_json: 'ALTER TABLE quiz_attempts ADD COLUMN topic_breakdown_json TEXT DEFAULT NULL',
        accuracy: 'ALTER TABLE quiz_attempts ADD COLUMN accuracy REAL DEFAULT 0',
        correct_count: 'ALTER TABLE quiz_attempts ADD COLUMN correct_count INTEGER DEFAULT 0',
        incorrect_count: 'ALTER TABLE quiz_attempts ADD COLUMN incorrect_count INTEGER DEFAULT 0',
        unanswered_count: 'ALTER TABLE quiz_attempts ADD COLUMN unanswered_count INTEGER DEFAULT 0',
        status: "ALTER TABLE quiz_attempts ADD COLUMN status VARCHAR(30) DEFAULT 'submitted'",
        guidelines_accepted_at: 'ALTER TABLE quiz_attempts ADD COLUMN guidelines_accepted_at TIMESTAMP NULL DEFAULT NULL',
        deadline_at: 'ALTER TABLE quiz_attempts ADD COLUMN deadline_at INTEGER NULL DEFAULT NULL',
      },
    },
  ];

  const pragmaRes = await executeTurso(tablesToCheck.map((t) => `PRAGMA table_info(${t.table});`));
  const alterStmts = [];
  tablesToCheck.forEach((spec, idx) => {
    const rows = pragmaRes[idx]?.response?.result?.rows || [];
    const existing = new Set(rows.map((r) => r[1]?.value));
    for (const [col, ddl] of Object.entries(spec.columns)) {
      if (!existing.has(col)) {
        alterStmts.push(ddl);
      }
    }
  });
  if (alterStmts.length > 0) {
    console.log(`Applying ${alterStmts.length} additive column(s)...`);
    await executeTurso(alterStmts);
  } else {
    console.log('All quiz schema columns already present.');
  }

  // 3. Duplicate prevention check (assign ownership to Jeet Pitale / 23ci2020044@gmail.com when present)
  const title = 'Chapter 6 – Creating an App';
  const lookup = await executeTurso([
    {
      sql: 'SELECT id FROM quizzes WHERE LOWER(TRIM(title)) = LOWER(TRIM(?)) LIMIT 1',
      args: [argText(title)],
    },
    "SELECT id FROM teachers WHERE LOWER(email) = '23ci2020044@gmail.com' LIMIT 1",
    'SELECT id FROM teachers ORDER BY id ASC LIMIT 1',
  ]);

  let quizId = lookup[0]?.response?.result?.rows?.[0]?.[0]?.value
    ? Number(lookup[0].response.result.rows[0][0].value)
    : null;
  const preferredTeacherId = lookup[1]?.response?.result?.rows?.[0]?.[0]?.value
    ? Number(lookup[1].response.result.rows[0][0].value)
    : null;
  const fallbackTeacherId = lookup[2]?.response?.result?.rows?.[0]?.[0]?.value
    ? Number(lookup[2].response.result.rows[0][0].value)
    : 1;
  const teacherId = preferredTeacherId || fallbackTeacherId;

  const instructions = [
    'All 30 questions are grounded strictly in Chapter 6 – Creating an App (Define, Design, Code, Test; Code.org App Lab; UI elements & properties; unique IDs; UI control blocks; History Flashcards; Welcome to the Zoo).',
    'There is no negative marking for incorrect or unanswered questions.',
    'You can switch freely between questions using Previous, Next, or the Question Palette. Responses are auto-saved continuously.',
    'Do not refresh unnecessarily, switch tabs, or leave the examination window—leaving or unfocusing the exam tab triggers automatic submission.',
    'The examination will automatically submit when the 30-minute timer expires.',
  ];

  if (quizId) {
    console.log(`Quiz "${title}" already exists (id=${quizId}). Checking questions count...`);
    const qCountRes = await executeTurso([
      { sql: 'SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ?', args: [argInt(quizId)] },
    ]);
    const existingCount = Number(qCountRes[0]?.response?.result?.rows?.[0]?.[0]?.value || 0);
    if (existingCount >= 30) {
      await executeTurso([
        {
          sql: 'UPDATE quizzes SET created_by_teacher_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
          args: [argInt(teacherId), argInt(quizId)],
        },
      ]);
      console.log(`Quiz id=${quizId} already has ${existingCount} questions (owner teacher_id=${teacherId}). Skipping to avoid duplicates.`);
      return;
    }
    await executeTurso([{ sql: 'DELETE FROM quiz_questions WHERE quiz_id = ?', args: [argInt(quizId)] }]);
  } else {
    const insertQuizRes = await executeTurso([
      {
        sql: `INSERT INTO quizzes
              (title, description, duration_minutes, total_marks, semester, created_by_teacher_id,
               subject, difficulty, negative_marking, easy_percentage, moderate_percentage,
               randomize_questions, randomize_options, require_guidelines, instructions_json)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
        args: [
          argText(title),
          argText('Assessment covering app development stages, Code.org App Lab UI design, unique IDs, UI control blocks, History Flashcards, testing, and Welcome to the Zoo.'),
          argInt(30),
          argInt(30),
          argInt(0), // 0 = All Semesters (editable in Admin Panel)
          argInt(teacherId),
          argText('Computer Science'),
          argText('Easy to Moderate'),
          argFloat(0),
          argInt(60),
          argInt(40),
          argInt(1),
          argInt(1),
          argInt(1),
          argText(JSON.stringify(instructions)),
        ],
      },
    ]);
    quizId = Number(insertQuizRes[0]?.response?.result?.last_insert_rowid);
    console.log(`Created quiz "${title}" with id=${quizId}.`);
  }

  // 4. Insert all 30 verified questions
  const insertQuestions = CHAPTER_6_QUESTIONS.map((q) => ({
    sql: `INSERT INTO quiz_questions
          (quiz_id, question_text, question_type, options_json, correct_answer, marks,
           topic, difficulty, explanation, accepted_answers_json)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
    args: [
      argInt(quizId),
      argText(q.question_text),
      argText(q.question_type),
      argText(JSON.stringify(q.options || [])),
      argText(q.correct_answer),
      argInt(q.marks),
      argText(q.topic),
      argText(q.difficulty),
      argText(q.explanation),
      argText(q.accepted_answers ? JSON.stringify(q.accepted_answers) : null),
    ],
  }));

  await executeTurso(insertQuestions);
  console.log(`Successfully inserted ${insertQuestions.length} verified questions for quiz id=${quizId}.`);
}

run().catch((err) => {
  console.error('Seeder failed:', err);
  process.exit(1);
});
